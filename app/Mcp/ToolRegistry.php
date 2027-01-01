<?php

namespace App\Mcp;

use App\Mcp\Tools\AddSupplierContactTool;
use App\Mcp\Tools\AnswerQuoteTool;
use App\Mcp\Tools\BillingAnalyticsTool;
use App\Mcp\Tools\CompareQuotesTool;
use App\Mcp\Tools\CreateCommitmentNoteTool;
use App\Mcp\Tools\CreatePriceSimulationTool;
use App\Mcp\Tools\CreateProductTool;
use App\Mcp\Tools\CreatePublicBodyTool;
use App\Mcp\Tools\CreateSupplierTool;
use App\Mcp\Tools\CreateTenderTool;
use App\Mcp\Tools\DashboardSummaryTool;
use App\Mcp\Tools\GetPublicBodyTool;
use App\Mcp\Tools\GetPublicNoticeTool;
use App\Mcp\Tools\GetSupplierTool;
use App\Mcp\Tools\GetTenderTool;
use App\Mcp\Tools\InformTenderResultsTool;
use App\Mcp\Tools\ListCommitmentNotesTool;
use App\Mcp\Tools\ListDocumentsTool;
use App\Mcp\Tools\ListPendingQuotesTool;
use App\Mcp\Tools\ListPriceSimulationsTool;
use App\Mcp\Tools\ListProductsTool;
use App\Mcp\Tools\ListPublicBodiesTool;
use App\Mcp\Tools\ListQuotesTool;
use App\Mcp\Tools\ListSegmentsTool;
use App\Mcp\Tools\ListSuppliersTool;
use App\Mcp\Tools\ListTendersTool;
use App\Mcp\Tools\McpTool;
use App\Mcp\Tools\PingTool;
use App\Mcp\Tools\PostSaleMarginsTool;
use App\Mcp\Tools\RequestQuotesTool;
use App\Mcp\Tools\SaveInvoiceTool;
use App\Mcp\Tools\SavePurchaseTool;
use App\Mcp\Tools\SearchPublicNoticesTool;
use App\Mcp\Tools\SetPurchaseReceivedTool;
use App\Mcp\Tools\SimulatePriceTool;
use App\Mcp\Tools\UpdateCommitmentNoteTool;
use App\Mcp\Tools\UpdateDocumentTool;
use App\Mcp\Tools\UpdatePriceSimulationTool;
use App\Mcp\Tools\UpdateProductTool;
use App\Mcp\Tools\UpdatePublicBodyTool;
use App\Mcp\Tools\UpdateSupplierContactTool;
use App\Mcp\Tools\UpdateSupplierTool;
use App\Mcp\Tools\UpdateTenderTool;

/**
 * Catálogo das ferramentas expostas pelo MCP: leitura para todo token; escrita (McpWriteTool) só para token com
 * permissão de escrita, e sempre em duas etapas (A04c §2).
 */
class ToolRegistry
{
    /** @return list<McpTool> */
    public function all(): array
    {
        return [
            app(PingTool::class),
            app(ListTendersTool::class),
            app(GetTenderTool::class),
            app(ListSuppliersTool::class),
            app(ListPendingQuotesTool::class),
            app(SimulatePriceTool::class),
            app(DashboardSummaryTool::class),
            app(PostSaleMarginsTool::class),
            app(CreateSupplierTool::class),
            app(AddSupplierContactTool::class),
            app(AnswerQuoteTool::class),
            app(CreateCommitmentNoteTool::class),
            app(CreateTenderTool::class),
            app(ListPublicBodiesTool::class),
            app(CreatePublicBodyTool::class),
            app(UpdatePublicBodyTool::class),
            app(ListProductsTool::class),
            app(BillingAnalyticsTool::class),
            app(UpdateTenderTool::class),
            app(RequestQuotesTool::class),
            app(ListQuotesTool::class),
            app(CompareQuotesTool::class),
            app(CreatePriceSimulationTool::class),
            app(UpdatePriceSimulationTool::class),
            app(ListPriceSimulationsTool::class),
            app(ListDocumentsTool::class),
            app(UpdateDocumentTool::class),
            app(SetPurchaseReceivedTool::class),
            app(SaveInvoiceTool::class),
            app(SavePurchaseTool::class),
            app(UpdateCommitmentNoteTool::class),
            app(InformTenderResultsTool::class),
            app(UpdateSupplierTool::class),
            app(UpdateSupplierContactTool::class),
            app(CreateProductTool::class),
            app(UpdateProductTool::class),
            app(GetSupplierTool::class),
            app(GetPublicBodyTool::class),
            app(ListCommitmentNotesTool::class),
            app(ListSegmentsTool::class),
            app(GetPublicNoticeTool::class),
            app(SearchPublicNoticesTool::class),
        ];
    }

    public function find(string $name): ?McpTool
    {
        foreach ($this->all() as $tool) {
            if ($tool->name() === $name) {
                return $tool;
            }
        }

        return null;
    }
}
