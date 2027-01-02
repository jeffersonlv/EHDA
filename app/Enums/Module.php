<?php

namespace App\Enums;

/**
 * Módulos da matriz de permissões (ADR-0012).
 *
 * "Margens e valores financeiros" só tem Ver e Exportar. Configurações (perfis,
 * usuários, permissões) fica fora da matriz: só o perfil Admin do sistema.
 */
enum Module: string
{
    case Tenders = 'tenders';
    case PostSale = 'post_sale';
    case PublicBodies = 'public_bodies';
    case Suppliers = 'suppliers';
    case Products = 'products';
    case Quotes = 'quotes';
    case Calculator = 'calculator';
    case Documents = 'documents';
    case Financials = 'financials';
    case PublicNotices = 'public_notices';
    case Kanban = 'kanban';

    /**
     * @return list<PermissionAction>
     */
    public function actions(): array
    {
        return match ($this) {
            self::Financials => [PermissionAction::View, PermissionAction::Export],
            // Licitações abertas do PNCP (ADR-0023): só leitura; a importação usa Criar em Editais.
            self::PublicNotices => [PermissionAction::View],
            // Kanban (ADR-0030): sem exportação.
            self::Kanban => [PermissionAction::View, PermissionAction::Create, PermissionAction::Update, PermissionAction::Delete],
            default => PermissionAction::cases(),
        };
    }

    public function supports(PermissionAction $action): bool
    {
        return in_array($action, $this->actions(), true);
    }

    public function label(): string
    {
        return __('permissions.modules.'.$this->value);
    }
}
