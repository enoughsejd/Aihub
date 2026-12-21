<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/ImageBuilder/LocalSdCppClient.php';

use MyAIHub\ImageBuilder\LocalSdCppClient;

assert(LocalSdCppClient::validJobId('123e4567-e89b-12d3-a456-426614174000'));
assert(!LocalSdCppClient::validJobId('../etc/passwd'));
assert(!LocalSdCppClient::validJobId('not-a-uuid'));

echo "LocalSdCppClient tests passed.\n";
