<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class ConnectedGitHub
{
    public static function config(): array
    {
        return (array) config('services.github_repositories');
    }

    public static function ready(): bool
    {
        $config = self::config();
        return !empty($config['id']) && !empty($config['secret']) && !empty($config['callback']);
    }

    public static function tokenRequest(): PendingRequest
    {
        return Http::acceptJson()->asForm()->connectTimeout(3)->timeout(10)->withoutRedirecting();
    }

    public static function api(string $token): PendingRequest
    {
        return Http::baseUrl('https://api.github.com')->withToken($token)->acceptJson()
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'TrazaCost'])
            ->connectTimeout(3)->timeout(10)->withoutRedirecting();
    }

    public static function connection(int $id): ?object
    {
        return DB::table('github_connections')->where('user_id', $id)->first();
    }

    public static function token(object $record): string
    {
        return Crypt::decryptString($record->token);
    }

    public static function selectable(array $repo, int $owner): bool
    {
        return ($repo['private'] ?? null) === false && ($repo['visibility'] ?? 'public') === 'public'
            && ((int) data_get($repo, 'owner.id') === $owner
                || data_get($repo, 'permissions.push') === true
                || data_get($repo, 'permissions.admin') === true);
    }
}
