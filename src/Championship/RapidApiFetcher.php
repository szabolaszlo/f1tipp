<?php

namespace App\Championship;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * RapidAPI (api-formula-1) letöltés. A timeout a cron miatt is kell: egy lógó API a PHP-FPM workert fogná meg.
 */
class RapidApiFetcher implements ChampionshipApiFetcher
{
    private const API_HOST = 'api-formula-1.p.rapidapi.com';

    public function __construct(private readonly ?string $apiKey)
    {
    }

    public function fetch(string $url): ?string
    {
        try {
            $response = (new Client(['timeout' => 5, 'connect_timeout' => 3]))->request('GET', $url, [
                'headers' => [
                    'x-rapidapi-host' => self::API_HOST,
                    'x-rapidapi-key' => $this->apiKey ?? '',
                ],
            ]);
        } catch (GuzzleException) {
            return null;
        }

        return (string) $response->getBody();
    }
}
