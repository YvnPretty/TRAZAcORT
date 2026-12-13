<?php

namespace App\Http\Controllers;

use App\Support\ConnectedGitHub as GitHub;
use App\Support\ProjectAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GitHubAccountController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        abort_unless(GitHub::ready(), 503, 'La conexión con GitHub aún no está configurada.');
        $id = (int) $request->validate(['project_id' => ['required', 'integer', 'min:1']])['project_id'];
        ProjectAccess::verify($request->user(), $id);
        $config = GitHub::config();
        $state = Str::random(64);
        $verifier = Str::random(64);
        $request->session()->put('github.connect', [
            'state' => $state, 'verifier' => $verifier, 'user' => $request->user()->id, 'project' => $id, 'until' => time() + 600,
        ]);
        $query = http_build_query([
            'client_id' => $config['id'], 'state' => $state, 'redirect_uri' => $config['callback'],
            'scope' => '', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);

        return response()->json(['url' => 'https://github.com/login/oauth/authorize?'.$query]);
    }

    public function callback(Request $request): RedirectResponse
    {
        if (!$request->user()?->active || !in_array($request->user()->role, ['administrador', 'gestor', 'colaborador', 'usuario'], true)) {
            return redirect('/?github=expired');
        }
        $flow = $request->session()->pull('github.connect');
        $code = $request->query('code');
        $state = $request->query('state');
        if (!is_array($flow) || $flow['user'] !== $request->user()->id || $flow['until'] < time()
            || !is_string($state) || !hash_equals($flow['state'], $state)) {
            return redirect('/?github=expired');
        }
        $back = '/?github_project='.(int) $flow['project'].'&github=';
        if (!ProjectAccess::allowed($request->user())->whereKey($flow['project'])->exists()) {
            return redirect('/?github=expired');
        }
        if (!is_string($code) || $code === '' || strlen($code) > 255 || !GitHub::ready()) {
            return redirect($back.'cancelled');
        }
        try {
            $config = GitHub::config();
            $response = GitHub::tokenRequest()->post('https://github.com/login/oauth/access_token', [
                'client_id' => $config['id'], 'client_secret' => $config['secret'],
                'redirect_uri' => $config['callback'], 'code' => $code, 'code_verifier' => $flow['verifier'],
            ]);
            $token = $response->json('access_token');
            if (!$response->successful() || !is_string($token) || $token === '') return redirect($back.'failed');
            $profile = GitHub::api($token)->get('/user');
            $login = $profile->json('login');
            $uid = $profile->json('id');
            if (!$profile->successful() || !is_int($uid) || !is_string($login)) return redirect($back.'failed');

            $old = GitHub::connection($request->user()->id);
            $match = DB::table('github_connections')->where('github_id', $uid)->value('user_id');
            if ($match !== null && (int) $match !== (int) $request->user()->id) return redirect($back.'in_use');
            $record = ['github_id' => $uid, 'login' => $login, 'token' => Crypt::encryptString($token), 'updated_at' => now()];
            if ($old) DB::table('github_connections')->where('user_id', $request->user()->id)->update($record);
            else DB::table('github_connections')->insert($record + ['user_id' => $request->user()->id, 'created_at' => now()]);
        } catch (ConnectionException|\Illuminate\Database\UniqueConstraintViolationException) {
            return redirect($back.'failed');
        }

        return redirect($back.'connected');
    }

    public function disconnect(Request $request): JsonResponse
    {
        DB::table('github_connections')->where('user_id', $request->user()->id)->delete();

        return response()->json(['connected' => false]);
    }
}
