<?php

use App\Support\AccessLogLine;
use Illuminate\Support\Facades\Log;

it('writes one access line per request to the access channel', function () {
    Log::shouldReceive('channel')->once()->with('access')->andReturnSelf();
    Log::shouldReceive('info')->once()->withArgs(function (string $message) {
        return str_contains($message, '"GET /nao-existe-xyz HTTP/1.1" 404')
            && AccessLogLine::parse($message) !== null;
    });

    $this->get('/nao-existe-xyz')->assertNotFound();
});

it('does not log the query string, so tokens never reach the access log', function () {
    Log::shouldReceive('channel')->once()->with('access')->andReturnSelf();
    Log::shouldReceive('info')->once()->withArgs(fn (string $message) => ! str_contains($message, 'segredo-123'));

    $this->get('/nao-existe-xyz?token=segredo-123')->assertNotFound();
});

it('does not log the health probe', function () {
    Log::shouldReceive('channel')->never();

    $this->get('/up')->assertOk();
});
