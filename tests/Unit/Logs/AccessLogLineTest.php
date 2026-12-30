<?php

use App\Support\AccessLogLine;

it('formats a request like an nginx combined log line, without the query string', function () {
    $line = AccessLogLine::format(
        ip: '177.10.0.5',
        at: new DateTimeImmutable('2026-12-30 12:00:00', new DateTimeZone('America/Sao_Paulo')),
        method: 'GET',
        path: '/editais/abc',
        protocol: 'HTTP/1.1',
        status: 404,
        bytes: 1234,
        referer: 'https://ehda.uailabs.net/painel?token=segredo',
        userAgent: 'Mozilla/5.0',
    );

    expect($line)
        ->toBe('177.10.0.5 - - [30/Dec/2026:12:00:00 -0300] "GET /editais/abc HTTP/1.1" 404 1234 "https://ehda.uailabs.net/painel" "Mozilla/5.0"')
        ->not->toContain('segredo');
});

it('neutralises line breaks and quotes so a request cannot forge log lines', function () {
    $line = AccessLogLine::format(
        ip: '1.2.3.4',
        at: new DateTimeImmutable('2026-12-30 12:00:00'),
        method: 'GET',
        path: "/x\n200 forjado",
        protocol: 'HTTP/1.1',
        status: 200,
        bytes: null,
        referer: '',
        userAgent: 'agente "ruim"'.chr(13),
    );

    expect(substr_count($line, "\n"))->toBe(0)
        ->and($line)->toContain('"agente \'ruim\'"')
        ->and(AccessLogLine::parse($line))->not->toBeNull();
});

it('parses a line it formatted, and ignores other lines', function () {
    $line = AccessLogLine::format('10.0.0.1', new DateTimeImmutable('2026-12-30 08:30:00'), 'POST', '/login', 'HTTP/1.1', 500, 80, '', 'curl/8');

    expect(AccessLogLine::parse($line))->toMatchArray([
        'ip' => '10.0.0.1',
        'method' => 'POST',
        'path' => '/login',
        'status' => 500,
        'bytes' => '80',
        'userAgent' => 'curl/8',
    ])
        ->and(AccessLogLine::parse('isto não é uma linha de acesso'))->toBeNull();
});

it('writes spaces in the path as %20 so the line keeps its shape', function () {
    $line = AccessLogLine::format('1.1.1.1', new DateTimeImmutable('2026-12-30 12:00:00'), 'GET', '/a b', 'HTTP/1.1', 200, 0, '', '');

    expect(AccessLogLine::parse($line)['path'])->toBe('/a%20b');
});
