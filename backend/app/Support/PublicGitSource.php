<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

final class PublicGitSource
{
    public static function load(string $repo, string $branch, string $sha, array $segments, callable $filter): array
    {
        return PublicGitRepository::inspect($repo, $branch, static function ($git) use ($repo, $sha, $segments, $filter) {
            $git(['cat-file', '-e', $sha.'^{commit}']);
            $root = $sha;
            $path = implode('/', $segments);
            if ($segments) {
                $found = self::parse($git(['ls-tree', '-z', $sha, '--', $path]))[0] ?? null;
                abort_unless($found && $found['name'] === $path, 404, 'Esta ruta no existe en el commit seleccionado.');
                if ($found['type'] === 'blob' && in_array($found['mode'], ['100644', '100755'], true)) {
                    return self::readText($repo, $sha, $segments);
                }
                if ($found['type'] !== 'tree') {
                    return ['kind' => 'unsupported'];
                }
                $root = $found['object'];
            }
            $items = collect(self::parse($git(['ls-tree', '-z', $root])))->filter(static fn ($row) =>
                in_array($row['mode'], ['040000', '100644', '100755'], true)
                && mb_check_encoding($row['name'], 'UTF-8') && $filter($row['name']));
            $entries = $items->sortBy(static fn ($row) => [$row['type'] !== 'tree', strtolower($row['name'])])
                ->take(250)->values()->map(static fn ($row) => [
                    'name' => $row['name'], 'path' => ($path ? $path.'/' : '').$row['name'],
                    'type' => $row['type'] === 'tree' ? 'dir' : 'file',
                ]);

            return ['kind' => 'directory', 'limited' => $items->count() > 250, 'entries' => $entries->all()];
        });
    }

    private static function parse(string $output): array
    {
        $result = [];
        foreach (explode("\0", $output) as $row) {
            if (preg_match('/\A([0-9]+) ([a-z]+) ([a-f0-9]{40})\t(.+)\z/s', $row, $parts)) {
                $result[] = ['mode' => $parts[1], 'type' => $parts[2], 'object' => $parts[3], 'name' => $parts[4]];
            }
        }

        return $result;
    }

    private static function readText(string $repo, string $sha, array $segments): array
    {
        $url = 'https://raw.githubusercontent.com/'.$repo.'/'.$sha.'/'.implode('/', array_map('rawurlencode', $segments));
        try {
            $response = Http::withOptions(['stream' => true, 'read_timeout' => 5, 'allow_redirects' => false])
                ->connectTimeout(3)->timeout(7)->get($url);
            abort_unless($response->successful(), 502, 'GitHub no devolvió el archivo.');
            $body = $response->toPsrResponse()->getBody();
            try {
                $text = '';
                while (strlen($text) <= 150000 && !$body->eof()) {
                    $chunk = $body->read(min(8192, 150001 - strlen($text)));
                    if ($chunk === '') break;
                    $text .= $chunk;
                }
            } finally {
                $body->close();
            }
        } catch (\Illuminate\Http\Client\ConnectionException|\RuntimeException) {
            abort(502, 'No se pudo descargar la vista previa del archivo.');
        }
        return strlen($text) <= 150000 && !str_contains($text, "\0") && mb_check_encoding($text, 'UTF-8')
            ? ['kind' => 'file', 'text' => $text] : ['kind' => 'unsupported'];
    }
}
