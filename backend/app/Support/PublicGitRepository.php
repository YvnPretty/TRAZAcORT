<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

final class PublicGitRepository
{
    public static function inspect(string $repo, string $branch, callable $read): mixed
    {
        $folder = sys_get_temp_dir().'/trazacost-'.bin2hex(random_bytes(12));
        if (!mkdir($folder, 0700)) {
            abort(502, 'No se pudo preparar la consulta a GitHub.');
        }
        $git = static function (array $args, int $seconds = 5) use ($folder): Process {
            return (new Process(array_merge(['git', '--literal-pathspecs', '-c', 'protocol.file.allow=never',
                '-c', 'http.followRedirects=false'], $args), $folder, [
                'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_CONFIG_GLOBAL' => '/dev/null',
                'GIT_TERMINAL_PROMPT' => '0', 'GIT_NO_LAZY_FETCH' => '1',
            ]))->setTimeout($seconds);
        };
        try {
            $init = $git(['init', '--quiet', '--bare']);
            $init->run();
            abort_unless($init->isSuccessful(), 502, 'No se pudo iniciar la lectura de Git.');
            $fetch = $git(['fetch', '--quiet', '--filter=blob:none', '--depth=16', '--no-tags',
                '--no-recurse-submodules', 'https://github.com/'.$repo.'.git',
                'refs/heads/'.$branch.':refs/heads/linked'], 11);
            $fetch->run();
            abort_unless($fetch->isSuccessful(), 422, 'No se encontró el repositorio público o la rama vinculada.');

            return $read(static function (array $args) use ($git): string {
                $process = $git($args);
                $process->run();
                abort_unless($process->isSuccessful(), 404, 'No se encontró este archivo o commit en la rama.');

                return $process->getOutput();
            });
        } catch (\Symfony\Component\Process\Exception\RuntimeException) {
            abort(502, 'No se pudo completar la lectura de GitHub. Vuelve a intentar.');
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public static function commits(string $repo, string $branch): array
    {
        return self::inspect($repo, $branch, static function ($git) use ($repo) {
            $output = $git(['log', '-12', '-z', '--format=%H%x00%s%x00%an%x00%aI', 'refs/heads/linked']);
            $chunks = array_chunk(explode("\0", rtrim($output, "\0")), 4);
            $commits = [];
            foreach ($chunks as $row) {
                if (count($row) !== 4 || !preg_match('/\A[a-f0-9]{40}\z/i', $row[0])) {
                    continue;
                }
                [$sha, $title, $author, $date] = $row;
                $commits[] = [
                    'sha' => $sha, 'title' => mb_scrub($title), 'author' => mb_scrub($author),
                    'github_login' => null, 'date' => $date, 'url' => 'https://github.com/'.$repo.'/commit/'.$sha,
                ];
            }

            return ['commits' => $commits, 'checked_at' => now()->toIso8601String()];
        });
    }
}
