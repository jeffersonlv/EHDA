<?php

namespace App\Mcp;

use App\Mcp\Tools\GetTenderTool;
use App\Mcp\Tools\ListPendingQuotesTool;
use App\Mcp\Tools\ListSuppliersTool;
use App\Mcp\Tools\ListTendersTool;
use App\Mcp\Tools\McpTool;
use App\Mcp\Tools\PingTool;
use App\Mcp\Tools\SimulatePriceTool;

/**
 * Catálogo das ferramentas expostas pelo MCP. Só leitura nesta entrega (A04c §2: escrita vem depois).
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
