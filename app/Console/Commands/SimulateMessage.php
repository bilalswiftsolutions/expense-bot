<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\HandleIncomingMessage;
use App\Actions\RegisterIncomingMessage;
use App\Data\InboundMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

#[Signature('bot:simulate
    {message : The text a user would send on WhatsApp}
    {--phone=966500000001 : The sender\'s phone number, digits only}')]
#[Description('Send a message to the bot from the terminal, without WhatsApp, and print its reply')]
class SimulateMessage extends Command
{
    public function handle(RegisterIncomingMessage $register, HandleIncomingMessage $handler): int
    {
        $phone = (string) $this->option('phone');

        if (! ctype_digit($phone)) {
            $this->error('The phone number must contain digits only.');

            return self::FAILURE;
        }

        $message = $register->handle(new InboundMessage(
            id: 'sim.'.Str::uuid()->toString(),
            from: $phone,
            type: 'text',
            text: (string) $this->argument('message'),
            profileName: 'Simulator',
        ));

        try {
            $reply = $handler->handle($message);
        } catch (Throwable $exception) {
            $this->error('The AI call failed: '.$exception->getMessage());
            $this->line('Check the EXPENSES_INTERPRETER_* values in .env: for Ollama, that it is running and the model is pulled; for a hosted provider, that its API key is set.');

            return self::FAILURE;
        }

        $message->refresh();

        $this->newLine();
        $this->line($reply->text);
        $this->newLine();

        if ($reply->imagePng !== null) {
            $path = 'charts/'.now()->format('Ymd-His').'.png';
            Storage::disk('local')->put($path, $reply->imagePng);

            $this->info('Chart saved to '.Storage::disk('local')->path($path));
        }

        $this->comment(sprintf(
            'intent: %s | tokens in/out: %d/%d',
            $message->intent->value ?? 'none',
            $message->ai_input_tokens ?? 0,
            $message->ai_output_tokens ?? 0,
        ));

        return self::SUCCESS;
    }
}
