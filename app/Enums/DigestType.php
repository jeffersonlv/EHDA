<?php

namespace App\Enums;

use App\Models\User;
use App\Services\Permissions\PermissionResolver;

/**
 * Tipos de alerta do resumo diário por e-mail (A03b). Cada tipo corresponde a um cartão e a um tipo de alerta do painel
 * (DashboardData) e só existe para quem tem "Ver" nos módulos de onde ele vem.
 */
enum DigestType: string
{
    case Sessions = 'sessions';
    case Pending = 'pending';
    case Quotes = 'quotes';
    case Documents = 'documents';
    case Deliveries = 'deliveries';

    public function label(): string
    {
        return __('digest.types.'.$this->value);
    }

    /**
     * Chave do cartão do painel.
     */
    public function cardKey(): string
    {
        return $this === self::Deliveries ? 'purchases' : $this->value;
    }

    /**
     * Tipo (kind) das linhas de alerta do painel.
     */
    public function alertKind(): string
    {
        return match ($this) {
            self::Sessions => 'session',
            self::Pending => 'pending',
            self::Quotes => 'quote',
            self::Documents => 'document',
            self::Deliveries => 'purchase',
        };
    }

    /**
     * Mesma regra de visibilidade do painel: sem "Ver" na fonte, o tipo não existe para o usuário.
     */
    public function visibleTo(User $user): bool
    {
        $resolver = app(PermissionResolver::class);

        return match ($this) {
            self::Sessions, self::Pending => $resolver->allows($user, Module::Tenders),
            self::Quotes => $resolver->allows($user, Module::Quotes),
            self::Documents => $resolver->allows($user, Module::Documents),
            self::Deliveries => $resolver->allows($user, Module::Tenders) && $resolver->allows($user, Module::PostSale),
        };
    }

    /**
     * @return list<self>
     */
    public static function visibleFor(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->visibleTo($user)));
    }
}
