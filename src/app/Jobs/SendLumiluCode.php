<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

final class SendLumiluCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $email, public readonly string $code, public readonly string $purpose) {}

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(): void
    {
        $subject = $this->purpose === 'verify' ? 'Tu código de Lumilu / Your Lumilu code' : 'Recupera tu contraseña de Lumilu / Reset your Lumilu password';
        $copy = '<h1>Lumilu</h1><p>Tu código es / Your code is:</p><h2>'.e($this->code).'</h2><p>Válido por 15 minutos. / Valid for 15 minutes.</p><p>Si no lo solicitaste, ignora este mensaje. / If you did not request it, ignore this message.</p>';
        Mail::mailer(config('lumilu.mailer'))->html($copy, fn ($message) => $message->from(config('lumilu.mail_from'), 'Lumilu')->to($this->email)->subject($subject));
    }
}
