<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class TecGymPuller
{
    public function __construct(private readonly TecGymImporter $importer) {}

    /**
     * Read-only pull. The only POST is the login call. Every other call is GET.
     * The password is not stored.
     */
    public function pull(User $actor, string $baseUrl, string $email, string $password): array
    {
        $base = $this->guardedBase($baseUrl);
        $login = Http::acceptJson()->timeout(30)->post($base.'/api/v1/auth/actions/authenticate', [
            'email' => $email,
            'password' => $password,
        ]);

        if (! $login->successful()) {
            throw ValidationException::withMessages([
                'email' => 'TecGym login failed. Check the email, password, and base URL.',
            ]);
        }

        $body = $login->json();
        $token = $body['data']['token'] ?? null;
        $branch = $body['data']['user']['branch'] ?? $body['data']['branch'][0]['_id'] ?? null;
        if (! $token || ! $branch) {
            throw ValidationException::withMessages(['email' => 'TecGym did not return a branch token.']);
        }

        $client = Http::acceptJson()->timeout(60)->withToken($token);
        $get = function (string $path) use ($client, $base) {
            $response = $client->get($base.'/api/v1/'.$path);
            if (! $response->successful()) {
                return null;
            }
            $json = $response->json();
            if (is_array($json) && array_key_exists('response', $json) && is_array($json['response'])) {
                return $json['response'];
            }
            if (is_array($json) && array_key_exists('data', $json) && is_array($json['data'])) {
                return $json['data'];
            }

            return is_array($json) ? $json : null;
        };

        $packages = $get('branches/'.$branch.'/package-builders') ?? [];
        $members = $get('branches/'.$branch.'/customers/actions/short') ?? [];
        $services = $get('branches/'.$branch.'/services') ?? [];
        $trainers = $get('branches/'.$branch.'/users/actions/trainers') ?? [];
        $fees = $get('branches/'.$branch.'/customer-fees') ?? [];

        $trainers = array_map(function ($row) {
            if (is_array($row)) {
                unset($row['password']);
            }

            return $row;
        }, is_array($trainers) ? $trainers : []);

        return $this->importer->import($actor, [
            'packages' => is_array($packages) ? $packages : [],
            'members' => is_array($members) ? $members : [],
            'services' => is_array($services) ? $services : [],
            'users' => $trainers,
            'fees' => is_array($fees) ? $fees : [],
        ]);
    }

    private function guardedBase(string $baseUrl): string
    {
        $parts = parse_url(trim($baseUrl));
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        if (! in_array($scheme, ['https', 'http'], true) || $host === '') {
            throw ValidationException::withMessages(['base_url' => 'Enter a full http or https URL.']);
        }
        $blocked = ['localhost', '127.0.0.1', '0.0.0.0', '::1'];
        if (in_array(strtolower($host), $blocked, true)) {
            throw ValidationException::withMessages(['base_url' => 'Local addresses are not allowed.']);
        }
        if (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw ValidationException::withMessages(['base_url' => 'Private network addresses are not allowed.']);
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }
}
