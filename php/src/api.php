<?php

/**
 * Cliente mínimo de la API FastAPI (http://api:8000 dentro del compose).
 * Devuelve el JSON decodificado o lanza RuntimeException.
 */
function api_request(string $method, string $path, ?array $data = null): array
{
    $baseUrl = rtrim(getenv('API_URL') ?: 'http://api:8000', '/');
    $ch = curl_init($baseUrl . $path);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
    ];
    if ($data !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($data);
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json', 'Accept: application/json'];
    }
    curl_setopt_array($ch, $opts);
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('No se pudo conectar con la API: ' . $error);
    }

    $data = json_decode($body, true);
    if ($status !== 200) {
        throw new RuntimeException($data['detail'] ?? 'Error de la API (HTTP ' . $status . ')');
    }
    return $data;
}

function api_get(string $path): array
{
    return api_request('GET', $path);
}
