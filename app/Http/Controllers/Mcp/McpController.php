<?php

namespace App\Http\Controllers\Mcp;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Http\Controllers\Controller;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\McpTool;
use App\Mcp\Tools\McpWriteTool;
use App\Models\AuditLog;
use App\Models\McpToken;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Endpoint POST /mcp (A04c §1): JSON-RPC 2.0 do protocolo MCP, em requisição e resposta, sem conexão longa.
 * Métodos: initialize, ping, tools/list e tools/call. Escrita (A04c §2): a primeira chamada só devolve a
 * prévia e guarda o pedido por 10 minutos; confirm_action grava uma única vez, com o mesmo token e usuário.
 * Cada chamada é auditada (A04c §3 item 8), sem o token.
 */
class McpController extends Controller
{
    public const CONFIRM_TOOL = 'confirm_action';

    public const PENDING_TTL_MINUTES = 10;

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

        /** @var McpToken $token */
        $token = $request->attributes->get('mcp_token');

        return match ($method) {
            'initialize' => $this->ok($id, [
                'protocolVersion' => config('mcp.protocol_version'),
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'EHDA', 'version' => '1'],
                'instructions' => __('mcp.server_instructions'),
            ]),
            'ping' => $this->ok($id, (object) []),
            'tools/list' => $this->ok($id, ['tools' => $this->catalog($registry, $token)]),
            'tools/call' => $this->call($request, $id, $params, $registry, $token),
            default => $this->rpcError($id, -32601, 'Método não existe neste servidor.'),
        };
    }

    /** @return list<array<string, mixed>> */
    private function catalog(ToolRegistry $registry, McpToken $token): array
    {
        $writable = $token->ability === 'write';

        $tools = array_filter($registry->all(), fn (McpTool $tool) => $writable || ! $tool instanceof McpWriteTool);

        $list = array_map(fn (McpTool $tool) => [
            'name' => $tool->name(),
            'description' => $tool->description(),
            'inputSchema' => $tool->inputSchema(),
        ], array_values($tools));

        if ($writable) {
            $list[] = [
                'name' => self::CONFIRM_TOOL,
                'description' => 'Grava uma prévia já mostrada ao usuário e por ele confirmada. Use só com o preview_id devolvido pela prévia.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['preview_id' => ['type' => 'string', 'description' => 'preview_id devolvido pela prévia.']],
                    'required' => ['preview_id'],
                    'additionalProperties' => false,
                ],
            ];
        }

        return $list;
    }

    private function call(Request $request, mixed $id, array $params, ToolRegistry $registry, McpToken $token): JsonResponse
    {
        $name = $params['name'] ?? null;
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        /** @var User $user */
        $user = $request->user();

        if ($name === self::CONFIRM_TOOL) {
            return $this->confirm($id, $arguments, $user, $token);
        }

        $tool = is_string($name) ? $registry->find($name) : null;

        if ($tool === null) {
            return $this->rpcError($id, -32602, 'Ferramenta desconhecida.');
        }

        if (! $this->allowsAll($user, $tool->permissions())) {
            $this->audit($user, $token, $tool->name(), $arguments, 0, true);

            return $this->ok($id, $this->toolResult(__('mcp.errors.no_permission'), true));
        }

        if ($tool instanceof McpWriteTool) {
            return $this->preview($id, $tool, $arguments, $user, $token);
        }

        try {
            $result = $tool->run($arguments, $user, $user->company);
        } catch (ValidationException $e) {
            $this->audit($user, $token, $tool->name(), $arguments, 0, false);

            return $this->ok($id, $this->toolResult($this->firstError($e), true));
        }

        $this->audit($user, $token, $tool->name(), $arguments, $result['rows'], false);

        return $this->ok($id, $this->toolResult($this->payload($result['data']), false));
    }

    /** Primeira etapa da escrita: valida, guarda o pedido e devolve a prévia. Nada é gravado aqui. */
    private function preview(mixed $id, McpWriteTool $tool, array $arguments, User $user, McpToken $token): JsonResponse
    {
        if ($token->ability !== 'write') {
            $this->audit($user, $token, $tool->name(), $arguments, 0, true);

            return $this->ok($id, $this->toolResult(__('mcp.errors.read_only_token'), true));
        }

        try {
            $prepared = $tool->prepare($arguments, $user, $user->company);
        } catch (ValidationException $e) {
            $this->audit($user, $token, $tool->name(), $arguments, 0, false);

            return $this->ok($id, $this->toolResult($this->firstError($e), true));
        }

        $previewId = (string) Str::uuid();

        Cache::put($this->pendingKey($previewId), [
            'token_id' => $token->getKey(),
            'user_id' => $user->getKey(),
            'tool' => $tool->name(),
            'prepared' => $prepared,
        ], now()->addMinutes(self::PENDING_TTL_MINUTES));

        $this->audit($user, $token, $tool->name(), $arguments, 0, false, 'preview');

        return $this->ok($id, $this->toolResult($this->encode([
            'aviso' => __('mcp.data_notice'),
            'status' => 'previa',
            'mensagem' => 'Nada foi gravado ainda. Mostre esta prévia ao usuário. Só se ele confirmar, chame confirm_action com este preview_id. A prévia vale por 10 minutos e só pode ser usada uma vez.',
            'preview_id' => $previewId,
            'previa' => $prepared,
        ]), false));
    }

    /** Segunda etapa: grava a prévia guardada, uma única vez, para o mesmo token e o mesmo usuário. */
    private function confirm(mixed $id, array $arguments, User $user, McpToken $token): JsonResponse
    {
        $previewId = $arguments['preview_id'] ?? null;

        if ($token->ability !== 'write') {
            $this->audit($user, $token, self::CONFIRM_TOOL, $arguments, 0, true);

            return $this->ok($id, $this->toolResult(__('mcp.errors.read_only_token'), true));
        }

        $pending = is_string($previewId) && preg_match('/^[0-9a-f-]{36}$/i', $previewId) === 1
            ? $this->consumePreview($previewId)
            : null;

        // Mesmo erro para "não existe", "expirou", "é de outro token/usuário": não revela nada.
        if (! is_array($pending) || $pending['token_id'] !== $token->getKey() || $pending['user_id'] !== $user->getKey()) {
            $this->audit($user, $token, self::CONFIRM_TOOL, $arguments, 0, true);

            return $this->ok($id, $this->toolResult(__('mcp.errors.preview_unavailable'), true));
        }

        $tool = app(ToolRegistry::class)->find($pending['tool']);

        if (! $tool instanceof McpWriteTool || ! $this->allowsAll($user, $tool->permissions())) {
            $this->audit($user, $token, self::CONFIRM_TOOL, $arguments, 0, true);

            return $this->ok($id, $this->toolResult(__('mcp.errors.no_permission'), true));
        }

        try {
            $result = $tool->execute($pending['prepared'], $user, $user->company);
        } catch (ValidationException $e) {
            $this->audit($user, $token, $tool->name(), $arguments, 0, false, 'confirm');

            return $this->ok($id, $this->toolResult($this->firstError($e), true));
        }

        $this->audit($user, $token, $tool->name(), ['preview_id' => $previewId], $result['rows'], false, 'confirm');

        return $this->ok($id, $this->toolResult($this->payload($result['data']), false));
    }

    private function pendingKey(string $previewId): string
    {
        return 'mcp-pending:'.$previewId;
    }

    /**
     * Retira a prévia do cache de forma exclusiva. O driver database não é atômico no pull() (get + forget),
     * então um lock por preview_id garante que só uma confirmação leia e apague. Sem o lock, a chamada é recusada.
     *
     * @return array<string, mixed>|null
     */
    private function consumePreview(string $previewId): ?array
    {
        $lock = Cache::lock('mcp-confirm-lock:'.$previewId, 10);

        if (! $lock->get()) {
            return null;
        }

        try {
            $pending = Cache::pull($this->pendingKey($previewId));
        } finally {
            $lock->release();
        }

        return is_array($pending) ? $pending : null;
    }

    /** @param  list<string>  $permissions */
    private function allowsAll(User $user, array $permissions): bool
    {
        $resolver = app(PermissionResolver::class);

        foreach ($permissions as $permission) {
            [$module, $action] = explode('.', $permission, 2);

            if (! $resolver->allows($user, Module::from($module), PermissionAction::from($action))) {
                return false;
            }
        }

        return true;
    }

    private function firstError(ValidationException $e): string
    {
        return (string) (collect($e->errors())->flatten()->first() ?? __('mcp.errors.invalid_input'));
    }

    /** @param  array<string, mixed>  $data */
    private function payload(array $data): string
    {
        return $this->encode(['aviso' => __('mcp.data_notice'), 'dados' => $data]);
    }

    /** @param  array<string, mixed>  $body */
    private function encode(array $body): string
    {
        return (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    private function toolResult(string $text, bool $isError): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    /**
     * Registra a chamada: quem, qual ferramenta, quais argumentos (só um recorte curto), quantas linhas saíram,
     * de que IP, e em que etapa da escrita (prévia ou confirmação). Nunca o token.
     */
    private function audit(User $user, McpToken $token, string $tool, array $arguments, int $rows, bool $denied, ?string $stage = null): void
    {
        $summary = [];

        foreach ($arguments as $key => $value) {
            $summary[$key] = is_scalar($value) ? mb_substr((string) $value, 0, 40) : '[estrutura]';
        }

        AuditLog::record('mcp.call', null, array_filter([
            'via' => 'mcp',
            'token_id' => $token->getKey(),
            'tool' => $tool,
            'stage' => $stage,
            'arguments' => $summary,
            'rows' => $rows,
            'denied' => $denied,
        ], fn ($v) => $v !== null), $user);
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
