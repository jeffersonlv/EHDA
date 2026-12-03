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
    protected $signature = 'ehda:mail-test {email : Destinatário da mensagem de teste} {--confirm : Permite enviar para um domínio diferente do remetente (MAIL_FROM_ADDRESS)}';

    protected $description = 'Envia uma mensagem de teste para validar a configuração de e-mail (SMTP)';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('E-mail inválido.');

            return self::FAILURE;
        }

        // REV12-07: o servidor compartilhado não vira relé: destino fora do domínio do remetente exige --confirm.
        $fromDomain = strtolower((string) substr(strrchr((string) config('mail.from.address'), '@') ?: '', 1));

        if (! $this->option('confirm') && strtolower((string) substr((string) strrchr($email, '@'), 1)) !== $fromDomain) {
            $this->components->error("O destinatário não é do domínio do remetente ({$fromDomain}). Repita com --confirm para enviar mesmo assim.");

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
