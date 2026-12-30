<?php
declare(strict_types=1);

use KodPazar\Core\{ApiTokens, Config, CoreVersion, Database, HttpError, Migrations, Mode};
use KodPazar\Domain\Events;
use KodPazar\Http\{ApiMutationInput, ApiResources};
use KodPazar\Modules\{Adapter, Manifest, StateMigrationAdapter, WebhookAdapter};

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/app/bootstrap.php';

function contract(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function sameEntries(array $expected, array $actual, string $message): void
{
    sort($expected, SORT_STRING);
    sort($actual, SORT_STRING);
    contract($expected === $actual, $message);
}

function specification(string $suffix = ''): array
{
    $doc = json_decode(file_get_contents(KP_ROOT.'/openapi'.$suffix.'.json'), true, 512, JSON_THROW_ON_ERROR);
    contract($doc['openapi'] === '3.1.0' && array_keys($doc['paths']) === ['/index.php'], 'Unexpected router '.$suffix);
    CoreVersion::validate($doc['info']['version']);
    return $doc;
}

// Check both directions, including extra documented methods, scopes or unselectable schemas.
$api = specification();
$routes = $scopes = [];
foreach (ApiResources::METHODS as $resource => $methods) {
    foreach ($methods as $method) {
        $routes[strtolower($method)][] = 'api/v1/'.$resource;
        $scopes[] = $resource.($method === 'GET' ? '.read' : '.write');
    }
}
sameEntries(array_values(array_unique($scopes)), ApiTokens::SCOPES, 'API scopes');
sameEntries(array_keys($routes), array_keys($api['paths']['/index.php']), 'REST verbs');
foreach ($routes as $verb => $expected) {
    $op = $api['paths']['/index.php'][$verb];
    contract($op['security'] === [['BearerToken' => []]], 'Bearer security '.$verb);
    sameEntries($expected, $op['parameters'][0]['schema']['enum'], 'Route enum '.$verb);
    sameEntries($expected, array_keys($op['x-resource-schemas']), 'Route schema keys '.$verb);
    $success = $op['responses'][$verb === 'post' ? 201 : 200]['content']['application/json']['schema'];
    if ($verb === 'get') {
        $schemas = array_column($success['properties']['data']['anyOf'], 'items');
    } else {
        contract($success['$ref'] === '#/components/schemas/WriteResult', 'Mutation response '.$verb);
        $schemas = $op['requestBody']['content']['application/json']['schema']['anyOf'];
    }
    sameEntries(array_values(array_unique($op['x-resource-schemas'])), array_column($schemas, '$ref'), 'Unreachable schema '.$verb);
}
$types = $api['components']['schemas']['OutboundEvent']['properties']['type']['enum'];
sameEntries(Events::TYPES, $types, 'Outbound event drift');
foreach (['provider' => ['webhook', 202, ['accepted','job_id']], 'billing' => ['billing-webhook', 200, ['accepted']]] as $kind => [$route, $code, $fields]) {
    $op = specification('-'.$kind.'-webhook')['paths']['/index.php']['post'];
    contract($op['parameters'][0]['schema']['const'] === $route, 'Webhook routing '.$kind);
    sameEntries($fields, $op['responses'][$code]['content']['application/json']['schema']['required'], 'Webhook receipt '.$kind);
}

// Legacy and central variant encodings remain individually valid, never in pairs.
$formats = ['attributes'=>['Size'=>'M'], 'attribute_values'=>[1=>2], 'global_variant_values'=>[3=>4]];
foreach ($formats as $key => $value) {
    contract(ApiMutationInput::validate('variants', [$key=>$value]) === [$key=>$value], 'Single variant format '.$key);
    foreach (array_keys($formats) as $other) {
        if (strcmp($key, $other) >= 0) continue;
        try {
            ApiMutationInput::validate('variants', [$key=>$value, $other=>$formats[$other]]);
            throw new RuntimeException('Mixed variant encodings accepted');
        } catch (HttpError $e) {
            contract($e->status === 422, 'Unexpected encoding rejection');
        }
        foreach (['VariantCreate','VariantPatch'] as $name) {
            $pairs = $api['components']['schemas'][$name]['not']['anyOf'];
            contract((bool)array_filter($pairs, fn($pair) => count($pair['required']) === 2 && !array_diff([$key,$other], $pair['required'])), 'Missing format exclusion '.$name);
        }
    }
}

// Exercise the actual published SDK sample and preserve positional and named argument compatibility.
$sdk = file_get_contents(KP_ROOT.'/SDK.md');
contract(preg_match('/\x60{3}json\s+(.+?)\s+\x60{3}/s', $sdk, $matches) === 1, 'SDK manifest example missing');
$sample = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
$legacy = Manifest::validate($sample);
contract($legacy['state_version'] === 0 && !($legacy['central_catalog'] ?? false), 'Legacy opt-in changed');
Manifest::validate(array_replace($sample, ['core_min'=>CoreVersion::current(), 'central_catalog'=>true]));
foreach ([['core_min'=>''], ['php_min'=>'not-a-version'], ['core_min'=>'1.0.x'], ['version'=>str_repeat('1',27).'.0.0'], ['core_min'=>'999.0.0'], ['php_min'=>'999.0']] as $invalid) {
    try {
        Manifest::validate(array_replace($sample, $invalid));
        throw new RuntimeException('Invalid module compatibility accepted');
    } catch (InvalidArgumentException $expected) {
        contract($expected->getMessage() !== '', 'Empty manifest error');
    }
}
foreach ([
    [Adapter::class, 'execute', ['operation'=>'string','credentials'=>'array','payload'=>'array','idempotencyKey'=>'string'], 'array'],
    [WebhookAdapter::class, 'verifyWebhook', ['credentials'=>'array','headers'=>'array','rawBody'=>'string'], '?array'],
    [StateMigrationAdapter::class, 'migrateState', ['state'=>'array','fromVersion'=>'int','toVersion'=>'int'], 'array']
] as [$class, $name, $args, $return]) {
    $method = new ReflectionMethod($class, $name);
    $actual = [];
    foreach ($method->getParameters() as $param) $actual[$param->getName()] = (string)$param->getType();
    contract($actual === $args && (string)$method->getReturnType() === $return && !$method->isStatic(), 'SDK signature '.$name);
}
echo 'PASS Core '.CoreVersion::current().' SDK sample, version guards, 3 interfaces, 3 OpenAPI contracts, '.count($scopes)." REST operations\n";

// CI runs this read-only check on the real installation fixture for every PHP/mode pair.
if (isset($argv[1])) {
    contract(getenv('KP_BROWSER_FIXTURE') === '1' && getenv('KODPAZAR_STORAGE'), 'Disposable fixture only');
    $config = Config::read();
    contract($config !== null, 'Missing installation');
    $mode = Mode::saas($config) ? (Mode::packages($config) ? 'saas' : 'saas-free') : 'personal';
    contract($mode === $argv[1], 'Wrong installation mode');
    $db = new Database($config);
    $versions = ['1.0.0'];
    foreach (glob(KP_ROOT.'/db/migrations/*.sql') as $file) {
        if (!Mode::saas($config) && str_ends_with($file, '-saas.sql')) continue;
        $versions[] = basename($file, '.sql');
    }
    sameEntries($versions, array_column($db->all('SELECT version FROM schema_versions'), 'version'), 'Installed migration inventory '.$mode);
    contract((new Migrations($db, $config['mode']))->pending() === [], 'Incomplete registry '.$mode);
    echo 'PASS '.$mode.' installed base + '.(count($versions)-1)." mode-specific migrations, no missing or unregistered SQL\n";
}
