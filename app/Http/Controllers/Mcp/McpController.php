<?php

namespace App\Http\Controllers\Mcp;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Http\Controllers\Controller;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\McpTool;
use App\Models\AuditLog;
use App\Models\McpToken;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Endpoint POST /mcp (A04c §1): JSON-RPC 2.0 do protocolo MCP, em requisição e resposta, sem conexão longa.
 * Métodos: initialize, ping, tools/list e tools/call. Cada chamada de ferramenta é auditada (A04c §3 item 8).
 */
class McpController extends Controller
{
    public function __invoke(Request $request, ToolRegistry $registry): JsonResponse
    {
        $body = $request->json()->all();

        if (! is_array($body) || $body === [] || (! array_is_list($body) && ! array_key_exists('method', $body))) {
            return $this->rpcError(null, -32600, 'Requisição inválida.');
        }

        // Mensagem sem id é notificação: resposta vazia (202), como manda o protocolo.
        if (! array_key_exists('id', $body) && isset($body['method'])) {
            return response()->json(null, 202);
        }

        $id = $body['id'] ?? null;
        $method = $body['method'] ?? null;
        $params = is_array($body['params'] ?? null) ? $body['params'] : [];

        return match ($method) {
            'initialize' => $this->ok($id, [
                'protocolVersion' => config('mcp.protocol_version'),
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'EHDA', 'version' => '1'],
                'instructions' => __('mcp.server_instructions'),
            ]),
            'ping' => $this->ok($id, (object) []),
            'tools/list' => $this->ok($id, ['tools' => $this->catalog($registry)]),
            'tools/call' => $this->call($request, $id, $params, $registry),
            default => $this->rpcError($id, -32601, 'Método não existe neste servidor.'),
        };
    }

    /** @return list<array<string, mixed>> */
    private function catalog(ToolRegistry $registry): array
    {
        return array_map(fn (McpTool $tool) => [
            'name' => $tool->name(),
            'description' => $tool->description(),
            'inputSchema' => $tool->inputSchema(),
        ], $registry->all());
    }

    private function call(Request $request, mixed $id, array $params, ToolRegistry $registry): JsonResponse
    {
        $name = $params['name'] ?? null;
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $tool = is_string($name) ? $registry->find($name) : null;

        if ($tool === null) {
            return $this->rpcError($id, -32602, 'Ferramenta desconhecida.');
        }

        /** @var User $user */
        $user = $request->user();
        /** @var McpToken $token */
        $token = $request->attributes->get('mcp_token');

        if ($tool->permission() !== null && ! $this->allowed($user, $tool->permission())) {
            $this->audit($user, $token, $tool, $arguments, 0, true);

            return $this->ok($id, $this->toolResult(__('mcp.errors.no_permission'), true));
        }

        try {
            $result = $tool->run($arguments, $user, $user->company);
        } catch (ValidationException $e) {
            $this->audit($user, $token, $tool, $arguments, 0, false);

            return $this->ok($id, $this->toolResult(collect($e->errors())->flatten()->first() ?? __('mcp.errors.invalid_input'), true));
        }

        $this->audit($user, $token, $tool, $arguments, $result['rows'], false);

        $payload = [
            'aviso' => __('mcp.data_notice'),
            'dados' => $result['data'],
        ];

        return $this->ok($id, $this->toolResult((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), false));
    }

    private function allowed(User $user, string $permission): bool
    {
        [$module, $action] = explode('.', $permission, 2);

        return app(PermissionResolver::class)->allows(
            $user,
            Module::from($module),
            PermissionAction::from($action),
        );
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    private function toolResult(string $text, bool $isError): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    /**
     * Registra a chamada: quem, qual ferramenta, quais argumentos (só os nomes e um recorte curto), quantas
     * linhas saíram e de que IP. Nunca o token nem o texto inteiro dos argumentos.
     */
    private function audit(User $user, McpToken $token, McpTool $tool, array $arguments, int $rows, bool $denied): void
    {
        $summary = [];

        foreach ($arguments as $key => $value) {
            $summary[$key] = is_scalar($value) ? mb_substr((string) $value, 0, 40) : '[estrutura]';
        }

        AuditLog::record('mcp.call', null, [
            'via' => 'mcp',
            'token_id' => $token->getKey(),
            'tool' => $tool->name(),
            'arguments' => $summary,
            'rows' => $rows,
            'denied' => $denied,
        ], $user);
    }

    private function ok(mixed $id, mixed $result): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    private function rpcError(mixed $id, int $code, string $message): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }
}
