<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

final class RepositoryIndex
{
    public static function key(string $repo, string $branch, string $sha): string
    {
        return 'repository-index:v1:'.hash('sha256', strtolower($repo)."\n".$branch."\n".$sha);
    }

    public static function get(string $repo, string $branch, string $sha, callable $blocked): array
    {
        $key = self::key($repo, $branch, $sha);
        if (($saved = Cache::get($key)) !== null) {
            return $saved;
        }

        return Cache::lock($key.':lock', 30)->block(16, fn () =>
            Cache::remember($key, 10800, fn () => PublicGitRepository::inspect($repo, $branch,
                static fn ($git) => self::parse($git(['ls-tree', '-rtz', $sha]), $blocked))));
    }

    public static function parse(string $output, callable $blocked): array
    {
        $entries = [];
        $bytes = 0;
        $limited = false;
        foreach (explode("\0", $output) as $row) {
            if (!preg_match('/\A(040000|100644|100755) (?:blob|tree) [a-f0-9]{40}\t(.+)\z/s', $row, $m)) {
                continue;
            }
            $path = $m[2];
            if (strlen($path) > 800 || !mb_check_encoding($path, 'UTF-8') ||
                preg_match('/[\x00-\x1f\x7f\\\\]/', $path)) {
                continue;
            }
            $parts = explode('/', $path);
            if (array_filter($parts, fn ($i) => $i === '' || $i === '.' || $i === '..' || $blocked($i))) {
                continue;
            }
            if (count($entries) >= 3000 || $bytes + strlen($path) > 260000) {
                $limited = true;
                break;
            }
            $entries[$path] = $m[1] === '040000' ? 'dir' : 'file';
            $bytes += strlen($path);
        }

        return ['kind' => 'index', 'limited' => $limited, 'paths' => (object) $entries];
    }
}
