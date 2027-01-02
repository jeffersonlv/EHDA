<?php

namespace App\Services\TwoFactor;

use App\Models\TwoFactorCredential;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

/**
 * Endereço que o aplicativo autenticador entende, como link e como desenho (gerado aqui, sem serviço externo).
 */
class QrCode
{
    public function __construct(private readonly Google2FA $totp) {}

    public function url(User $user, TwoFactorCredential $credential): string
    {
        return $this->totp->getQRCodeUrl((string) config('app.name'), $user->email, $credential->secret);
    }

    /**
     * Imagem em data URI: a CSP permite "data:" em img-src.
     */
    public function image(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
