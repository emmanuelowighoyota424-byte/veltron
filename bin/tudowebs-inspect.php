<?php
declare(strict_types=1);

use Veltron\Services\TudowebsClient;
use Veltron\Support\Env;

/**
 * Read-only Tudowebs contract inspection.
 * Prints response structure only; provider records and credentials are never printed.
 * Run: php bin/tudowebs-inspect.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/Support/Env.php';
require_once dirname(__DIR__) . '/app/Services/TudowebsClient.php';

Env::load(dirname(__DIR__) . '/.env');

$baseUrl = getenv('TUDOWEBS_BASE_URL') ?: 'https://tudowebs.com/api/v1';
$apiKey = getenv('TUDOWEBS_API_KEY') ?: '';

function describeShape(mixed $value, int $depth = 0): array|string
{
    if (is_array($value)) {
        if (array_is_list($value)) {
            $description = ['type' => 'array', 'count' => count($value)];
            if (isset($value[0]) && $depth < 2) {
                $description['first_item'] = describeShape($value[0], $depth + 1);
            }
            return $description;
        }
        $fields = [];
        foreach ($value as $key => $item) {
            $fields[(string)$key] = $depth >= 2
                ? get_debug_type($item)
                : describeShape($item, $depth + 1);
        }
        return ['type' => 'object', 'fields' => $fields];
    }
    return get_debug_type($value);
}

try {
    $client = new TudowebsClient($baseUrl, $apiKey);
    foreach (['catalog' => 'catalog', 'plan' => 'plan'] as $label => $operation) {
        $response = $client->{$operation}();
        echo strtoupper($label) . PHP_EOL;
        echo json_encode(describeShape($response), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Tudowebs inspection failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
