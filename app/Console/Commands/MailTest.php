<?php

namespace App\Console\Commands;

use App\Mail\MailTestMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envia uma mensagem de teste simples para validar o SMTP (A03b, homologação). Não lê dados de empresa.
 */
class MailTest extends Command
{
    protected $signature = 'ehda:mail-test {email : Destinatário da mensagem de teste}';

    protected $description = 'Envia uma mensagem de teste para validar a configuração de e-mail (SMTP)';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('E-mail inválido.');

            return self::FAILURE;
        }

        $mailer = (string) config('mail.default');

        if ($mailer === 'log') {
            $this->components->warn('MAIL_MAILER=log: a mensagem só iria para o log. Configure MAIL_MAILER=smtp e as chaves MAIL_* no .env e tente de novo.');

            return self::FAILURE;
        }

        try {
            Mail::to($email)->send(new MailTestMessage);
        } catch (Throwable $e) {
            $this->components->error('Falha no envio ('.class_basename($e).'): '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Mensagem de teste enviada para {$email} (mailer: {$mailer}).");

        return self::SUCCESS;
    }
}
