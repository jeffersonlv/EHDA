<?php

namespace App\Support;

/**
 * Payload do aviso "Desfazer" (P2 da UX): a tela mostra a mensagem e um botão que chama a rota de restauração.
 */
final class Undo
{
    /**
     * @return array{url: string, message: string}
     */
    public static function flash(string $restoreUrl, string $message): array
    {
        return ['url' => $restoreUrl, 'message' => $message];
    }
}
