<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\ChartRenderer;
use App\Data\BotReply;
use App\Data\InterpretedMessage;
use App\Enums\IncomingMessageStatus;
use App\Enums\MessageIntent;
use App\Enums\SummaryPeriod;
use App\Models\IncomingMessage;
use App\Models\User;
use App\Services\Interpretation\MessageInterpreter;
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
        $interpreted = $this->interpreter->interpret($user, (string) $message->body);

        $respond = function () use ($user, $message, $interpreted): BotReply {
            $reply = $this->replyTo($user, $message, $interpreted);

            $message->update([
                'status' => IncomingMessageStatus::Processed,
                'intent' => $interpreted->intent,
                'ai_input_tokens' => $interpreted->inputTokens,
                'ai_output_tokens' => $interpreted->outputTokens,
                'processed_at' => now(),
            ]);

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
        return in_array($intent, [MessageIntent::LogExpenses, MessageIntent::UndoLast], true);
    }

    private function replyTo(User $user, IncomingMessage $message, InterpretedMessage $interpreted): BotReply
    {
        return match ($interpreted->intent) {
            MessageIntent::LogExpenses => $this->logExpenses($user, $message, $interpreted),
            MessageIntent::ShowSummary => $this->showSummary($user, $interpreted->period ?? SummaryPeriod::ThisMonth),
            MessageIntent::UndoLast => $this->undoLast($user),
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
            monthExpenses: $this->report->expenses($user, SummaryPeriod::ThisMonth),
            todayTotal: $this->report->total($user, SummaryPeriod::Today),
            monthTotal: $this->report->total($user, SummaryPeriod::ThisMonth),
            currency: $user->currency,
            clarification: $interpreted->clarification,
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
}
