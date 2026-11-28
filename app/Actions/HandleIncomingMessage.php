<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\ChartRenderer;
use App\Data\BotReply;
use App\Data\DeleteRequest;
use App\Data\InterpretedMessage;
use App\Enums\DeleteScope;
use App\Enums\IncomingMessageStatus;
use App\Enums\MessageIntent;
use App\Enums\SummaryPeriod;
use App\Models\IncomingMessage;
use App\Models\User;
use App\Services\Interpretation\MessageInterpreter;
use App\Services\PendingDeletions;
use App\Services\Reports\ExpenseReport;
use App\Support\ReplyFormatter;
use Illuminate\Support\Facades\DB;

/**
 * The whole journey of one message: understand it, act on it, and build the
 * reply. Sending the reply is the caller's job, which keeps this class the
 * same whether the message came from WhatsApp or from the simulator command.
 */
final readonly class HandleIncomingMessage
{
    public function __construct(
        private MessageInterpreter $interpreter,
        private RecordExpenses $recordExpenses,
        private UndoLastEntry $undoLastEntry,
        private DeleteExpenses $deleteExpenses,
        private PendingDeletions $pendingDeletions,
        private ExpenseReport $report,
        private ChartRenderer $charts,
        private ReplyFormatter $format,
    ) {}

    public function handle(IncomingMessage $message): BotReply
    {
        if (! $message->isText() || blank($message->body)) {
            $message->update([
                'status' => IncomingMessageStatus::Ignored,
                'processed_at' => now(),
            ]);

            return new BotReply($this->format->unsupportedMessageType());
        }

        $user = $message->loadMissing('user')->user;

        $pending = $this->pendingDeletions->pull($user);

        if ($pending instanceof DeleteRequest && $this->pendingDeletions->isConfirmation($message->body)) {
            return DB::transaction(fn (): BotReply => $this->confirmDeletion($user, $message, $pending));
        }

        if ($pending instanceof DeleteRequest && $this->pendingDeletions->isCancellation($message->body)) {
            $this->markProcessed($message, MessageIntent::DeleteExpenses);

            return new BotReply($this->format->deletionCancelled());
        }

        $interpreted = $this->interpreter->interpret($user, (string) $message->body);

        $respond = function () use ($user, $message, $interpreted): BotReply {
            $reply = $this->replyTo($user, $message, $interpreted);

            $this->markProcessed($message, $interpreted->intent, $interpreted->inputTokens, $interpreted->outputTokens);

            return $reply;
        };

        return $this->changesData($interpreted->intent) ? DB::transaction($respond) : $respond();
    }

    /**
     * Saving or removing expenses and marking the message as processed must
     * succeed or fail together. Otherwise a retried job could record the same
     * expenses twice, or undo twice.
     */
    private function changesData(MessageIntent $intent): bool
    {
        return in_array($intent, [MessageIntent::LogExpenses, MessageIntent::UndoLast, MessageIntent::DeleteExpenses], true);
    }

    private function markProcessed(IncomingMessage $message, MessageIntent $intent, int $inputTokens = 0, int $outputTokens = 0): void
    {
        $message->update([
            'status' => IncomingMessageStatus::Processed,
            'intent' => $intent,
            'ai_input_tokens' => $inputTokens,
            'ai_output_tokens' => $outputTokens,
            'processed_at' => now(),
        ]);
    }

    private function replyTo(User $user, IncomingMessage $message, InterpretedMessage $interpreted): BotReply
    {
        return match ($interpreted->intent) {
            MessageIntent::LogExpenses => $this->logExpenses($user, $message, $interpreted),
            MessageIntent::ShowSummary => $this->showSummary($user, $interpreted->period ?? SummaryPeriod::ThisMonth),
            MessageIntent::UndoLast => $this->undoLast($user),
            MessageIntent::DeleteExpenses => $this->deleteExpenses($user, $interpreted->delete),
            MessageIntent::Help => new BotReply($this->format->help()),
            MessageIntent::Unknown => new BotReply($this->format->unknown($interpreted->clarification)),
        };
    }

    private function logExpenses(User $user, IncomingMessage $message, InterpretedMessage $interpreted): BotReply
    {
        if ($interpreted->expenses === []) {
            return new BotReply($this->format->noExpensesFound($interpreted->clarification));
        }

        $expenses = $this->recordExpenses->handle($user, $message, $interpreted->expenses);

        return new BotReply($this->format->expensesRecorded(
            expenses: $expenses,
            earlierThisMonth: $this->report->expenses($user, SummaryPeriod::ThisMonth)
                ->whereNotIn('id', $expenses->pluck('id')->all()),
            todayTotal: $this->report->total($user, SummaryPeriod::Today),
            monthTotal: $this->report->total($user, SummaryPeriod::ThisMonth),
            currency: $user->currency,
            clarification: $interpreted->clarification,
            statedTotal: $interpreted->statedTotal,
            truncated: $interpreted->truncated,
        ));
    }

    private function showSummary(User $user, SummaryPeriod $period): BotReply
    {
        $summary = $this->report->summary($user, $period);

        return new BotReply(
            text: $this->format->summary($summary),
            imagePng: $this->charts->categoryBreakdown($summary),
            imageCaption: $this->format->chartCaption($summary),
        );
    }

    private function undoLast(User $user): BotReply
    {
        $removed = $this->undoLastEntry->handle($user);

        return new BotReply(
            $removed->isEmpty() ? $this->format->nothingToUndo() : $this->format->undone($removed)
        );
    }

    /**
     * One item is deleted at once, and the reply names it. A month or
     * everything is only counted, and the user is asked to confirm.
     */
    private function deleteExpenses(User $user, ?DeleteRequest $request): BotReply
    {
        if (! $request instanceof DeleteRequest) {
            return new BotReply($this->format->askWhatToDelete());
        }

        if ($request->scope === DeleteScope::Item) {
            [$expense, $otherMatches] = $this->deleteExpenses->findItem($user, $request);

            if ($expense === null) {
                return new BotReply($this->format->itemNotFound((string) $request->description));
            }

            $this->deleteExpenses->deleteItem($expense);

            return new BotReply($this->format->itemDeleted($expense, $otherMatches));
        }

        $preview = $this->deleteExpenses->preview($user, $request);

        if ($preview->isEmpty()) {
            return new BotReply($this->format->nothingToDelete($request));
        }

        $this->pendingDeletions->remember($user, $request);

        return new BotReply($this->format->confirmDeletion($request, $preview, $user->currency));
    }

    private function confirmDeletion(User $user, IncomingMessage $message, DeleteRequest $request): BotReply
    {
        $deleted = $this->deleteExpenses->delete($user, $request);

        $this->markProcessed($message, MessageIntent::DeleteExpenses);

        return new BotReply($this->format->deleted($request, $deleted, $user->currency));
    }
}
