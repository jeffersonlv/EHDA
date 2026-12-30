<?php

use App\Support\LogFiles;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/ehda-logfiles-'.bin2hex(random_bytes(4));
    mkdir($this->dir);
});

afterEach(function () {
    array_map('unlink', glob($this->dir.'/*') ?: []);
    rmdir($this->dir);
});

it('returns the last lines of a file in order, even when the file is bigger than one read', function () {
    $path = $this->dir.'/big.log';
    $lines = array_map(fn (int $i) => sprintf('linha %05d %s', $i, str_repeat('x', 200)), range(1, 2000));
    file_put_contents($path, implode("\n", $lines)."\n");

    $tail = LogFiles::tail($path, 5);

    expect($tail)->toBe(array_slice($lines, -5));
});

it('returns everything when the file is shorter than the limit', function () {
    $path = $this->dir.'/short.log';
    file_put_contents($path, "a\nb\nc\n");

    expect(LogFiles::tail($path, 50))->toBe(['a', 'b', 'c']);
});

it('returns nothing for missing or empty files', function () {
    file_put_contents($this->dir.'/vazio.log', '');

    expect(LogFiles::tail($this->dir.'/nao-existe.log', 10))->toBe([])
        ->and(LogFiles::tail($this->dir.'/vazio.log', 10))->toBe([]);
});

it('reads the newest files first and keeps chronological order across them', function () {
    file_put_contents($this->dir.'/access-2026-12-28.log', "antigo 1\nantigo 2\n");
    file_put_contents($this->dir.'/access-2026-12-29.log', "meio 1\nmeio 2\n");
    file_put_contents($this->dir.'/access-2026-12-30.log', "novo 1\n");
    touch($this->dir.'/access-2026-12-28.log', time() - 3000);
    touch($this->dir.'/access-2026-12-29.log', time() - 2000);
    touch($this->dir.'/access-2026-12-30.log', time() - 1000);

    expect(LogFiles::newest($this->dir, 'access-*.log', 3))->toBe(['meio 1', 'meio 2', 'novo 1'])
        ->and(LogFiles::newest($this->dir, 'access-*.log', 10))->toBe(['antigo 1', 'antigo 2', 'meio 1', 'meio 2', 'novo 1'])
        ->and(LogFiles::newest($this->dir, 'laravel*.log', 10))->toBe([]);
});
