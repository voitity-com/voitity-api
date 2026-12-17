<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

final class SendMySalmoMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $email,
        public readonly string $language,
        public readonly ?string $resetToken = null,
    ) {}

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(): void
    {
        $english = $this->language === 'en';
        $home = rtrim(config('mysalmo.public_origin'), '/').($english ? '/en' : '/es');
        $url = $this->resetToken ? $home.'#reset='.$this->resetToken : $home;
        $subject = match (true) {
            $this->resetToken !== null => $english ? 'Reset your MySalmo password' : 'Recupera tu contraseña de MySalmo',
            default => $english ? 'Welcome to MySalmo' : 'Bienvenido a MySalmo',
        };
        $copy = $this->resetToken
            ? ($english ? 'Use this link within 30 minutes to choose a new password. You can ignore this email if you did not request it.'
                : 'Usa este enlace en los próximos 30 minutos para elegir una nueva contraseña. Si no lo solicitaste, puedes ignorar este correo.')
            : ($english ? 'Read, listen to and save your favorite Psalms in MySalmo.'
                : 'Ya puedes leer, escuchar y guardar tus salmos favoritos en MySalmo.');
        $label = $this->resetToken ? ($english ? 'Choose a new password' : 'Elegir nueva contraseña')
            : ($english ? 'Open MySalmo' : 'Abrir MySalmo');
        $html = '<h1>'.e($subject).'</h1><p>'.e($copy).'</p><p><a href="'.e($url).'">'.e($label).'</a></p>';

        Mail::mailer(config('mysalmo.mailer'))->html($html, function ($message) use ($subject) {
            $message->from(config('mysalmo.mail_from'), 'MySalmo')->to($this->email)->subject($subject);
        });
    }
}
