<?php

/**
 * HTTP regression test against an installed Joomla test instance.
 * Run inside its container: php /tmp/joomla-export-security.php [--baseline]
 * Fixtures are isolated and removed even when an assertion fails.
 */

declare(strict_types=1);

require '/var/www/html/configuration.php';

$config = new JConfig();
$db = new mysqli($config->host, $config->user, $config->password, $config->db);
$db->set_charset('utf8mb4');
$prefix = $config->dbprefix;
$name = 'cbng_export_' . bin2hex(random_bytes(6));
$baseline = in_array('--baseline', $argv, true);
$cleanup = [];
$adminCookie = tempnam(sys_get_temp_dir(), 'cbng-admin-');
$guestCookie = tempnam(sys_get_temp_dir(), 'cbng-guest-');
$cookie = tempnam(sys_get_temp_dir(), 'cbng-cookie-');

function insertFixture(string $table, array $values): int
{
    global $db, $prefix, $cleanup;
    $columns = implode(',', array_map(static fn(string $column): string => '`' . $column . '`', array_keys($values)));
    $statement = $db->prepare('INSERT INTO `' . $prefix . $table . '` (' . $columns . ') VALUES ('
        . implode(',', array_fill(0, count($values), '?')) . ')');
    $statement->execute(array_values($values));
    $id = (int) $db->insert_id;
    if ($id > 0) {
        $cleanup[] = ['table' => $table, 'id' => $id];
    }
    return $id;
}

function updateFixture(int $id, array $values): void
{
    global $db, $prefix;
    $assignments = implode(',', array_map(static fn(string $column): string => '`' . $column . '` = ?', array_keys($values)));
    $statement = $db->prepare('UPDATE `' . $prefix . 'contentbuilderng_forms` SET ' . $assignments . ' WHERE id = ?');
    $statement->execute([...array_values($values), $id]);
}

function request(array $query, bool $authenticated = false, ?array $post = null, bool $admin = false): array
{
    global $cookie, $guestCookie, $adminCookie;
    $curl = curl_init('http://127.0.0.1/' . ($admin ? 'administrator/' : '') . 'index.php?' . http_build_query($query));
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => $post === null, CURLOPT_MAXREDIRS => 5,
    ]);
    $jar = $admin ? $adminCookie : ($authenticated ? $cookie : $guestCookie);
    curl_setopt_array($curl, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $response = curl_exec($curl);
    if ($response === false) {
        throw new RuntimeException('HTTP request failed: ' . curl_error($curl));
    }
    $result = [
        'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        'headers' => substr($response, 0, curl_getinfo($curl, CURLINFO_HEADER_SIZE)),
        'body' => substr($response, curl_getinfo($curl, CURLINFO_HEADER_SIZE)),
    ];
    curl_close($curl);
    return $result;
}

function expectResponse(string $label, array $response, int $status, array $present = [], array $absent = []): void
{
    if ($response['status'] !== $status) {
        throw new RuntimeException($label . ': expected HTTP ' . $status . ', got ' . $response['status']
            . ' (' . substr(strip_tags($response['body']), 0, 250) . ')');
    }
    $isDownload = stripos($response['headers'], 'Content-Disposition: attachment') !== false;
    if ($status !== 200) {
        if ($isDownload || str_starts_with($response['body'], 'PK')) {
            throw new RuntimeException($label . ': denied request returned a download');
        }
    } elseif ($present !== []) {
        if (!$isDownload) {
            throw new RuntimeException($label . ': XLSX attachment missing');
        }
        $path = tempnam(sys_get_temp_dir(), 'cbng-xlsx-');
        try {
            file_put_contents($path, $response['body']);
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                throw new RuntimeException($label . ': invalid XLSX archive');
            }
            $xml = (string) $zip->getFromName('xl/sharedStrings.xml');
            $xml .= (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            foreach ($present as $value) {
                if (!str_contains($xml, $value)) {
                    throw new RuntimeException($label . ': missing fixture value ' . $value);
                }
            }
            foreach ($absent as $value) {
                if (str_contains($xml, $value)) {
                    throw new RuntimeException($label . ': leaked fixture value ' . $value);
                }
            }
        } finally {
            unlink($path);
        }
    }
    echo 'PASS ' . $label . ' (HTTP ' . $status . ")\n";
}

function exportLink(int $id, bool $authenticated): array
{
    $list = request(['option' => 'com_contentbuilderng', 'view' => 'list', 'id' => $id], $authenticated);
    expectResponse('List access', $list, 200);
    if (!preg_match('/cb_export_context=([a-f0-9]{32})/', $list['body'], $match)) {
        throw new RuntimeException('Missing authorised XLSX link');
    }
    return ['cb_export_context' => $match[1]];
}

function permissionConfig(bool $public, bool $export = true): string
{
    $permissions = [2 => ['listaccess' => true, 'view' => true, 'api' => true, 'export' => $export]];
    if ($public) {
        $permissions[1] = ['listaccess' => true, 'view' => true, 'export' => $export];
    }
    return base64_encode('j:' . json_encode(['permissions_fe' => $permissions], JSON_THROW_ON_ERROR));
}

try {
    $password = bin2hex(random_bytes(18));
    $userId = insertFixture('users', [
        'name' => $name, 'username' => $name, 'email' => $name . '@example.invalid',
        'password' => password_hash($password, PASSWORD_BCRYPT), 'block' => 0, 'params' => '{}',
        'registerDate' => gmdate('Y-m-d H:i:s'),
    ]);
    $db->query('INSERT INTO `' . $prefix . 'user_usergroup_map` (user_id, group_id) VALUES (' . $userId . ', 2)');

    $login = request(['option' => 'com_users', 'view' => 'login'], true);
    if (!preg_match('/name="([a-f0-9]{32})" value="1"/', $login['body'], $token)) {
        throw new RuntimeException('Joomla login CSRF token missing');
    }
    $login = request(['option' => 'com_users', 'task' => 'user.login'], true, [
        'username' => $name, 'password' => $password, $token[1] => '1',
        'return' => base64_encode('index.php?option=com_users&view=profile'),
    ]);
    expectResponse('Registered login', $login, 303);

    $storageTable = $prefix . $name;
    $db->query('CREATE TABLE `' . $storageTable . '` (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,'
        . ' user_id INT NOT NULL DEFAULT 0, marker VARCHAR(100) NOT NULL)');
    $storageId = insertFixture('contentbuilderng_storages', ['name' => $storageTable, 'title' => $name, 'bytable' => 1, 'published' => 1]);
    $fieldId = insertFixture('contentbuilderng_storage_fields', ['storage_id' => $storageId, 'name' => 'marker', 'title' => 'Marker', 'published' => 1]);
    $sources = [['type' => 'com_contentbuilderng', 'reference' => $storageId, 'field' => $fieldId, 'records' => []]];
    foreach (['OWNER-PUBLISHED', 'OTHER-PUBLISHED', 'OWNER-UNPUBLISHED'] as $index => $marker) {
        $db->query('INSERT INTO `' . $storageTable . '` (user_id, marker) VALUES ('
            . ($index === 1 ? 0 : $userId) . ', "' . $marker . '")');
        $sources[0]['records'][] = (int) $db->insert_id;
    }

    $bfExists = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($prefix . 'facileforms_forms') . "'")->num_rows > 0;
    if ($bfExists) {
        $bfForm = insertFixture('facileforms_forms', ['name' => $name, 'title' => $name, 'published' => 1]);
        $bfElement = insertFixture('facileforms_elements', ['form' => $bfForm, 'name' => 'marker', 'title' => 'Marker', 'type' => 'Text', 'published' => 1]);
        $bfRecords = [];
        foreach (['OWNER-PUBLISHED', 'OTHER-PUBLISHED', 'OWNER-UNPUBLISHED'] as $index => $marker) {
            $recordId = insertFixture('facileforms_records', ['form' => $bfForm, 'name' => $name, 'title' => $name, 'user_id' => $index === 1 ? 0 : $userId, 'state' => 1]);
            insertFixture('facileforms_subrecords', ['record' => $recordId, 'element' => $bfElement, 'name' => 'marker', 'title' => 'Marker', 'type' => 'Text', 'value' => $marker]);
            $bfRecords[] = $recordId;
        }
        $sources[] = ['type' => 'com_breezingformsng', 'reference' => $bfForm, 'field' => $bfElement, 'records' => $bfRecords];
    }

    foreach ($sources as $source) {
        $type = $source['type'];
        $formId = insertFixture('contentbuilderng_forms', [
            'type' => $type, 'reference_id' => $source['reference'], 'name' => $name, 'title' => $name,
            'published' => 1, 'export_xls' => 0, 'config' => permissionConfig(false),
        ]);
        insertFixture('contentbuilderng_elements', [
            'form_id' => $formId, 'reference_id' => (string) $source['field'], 'label' => 'Marker',
            'published' => 1, 'export_include' => 1, 'list_include' => 1, 'api_allowed' => 1, 'type' => 'text',
        ]);
        foreach ($source['records'] as $index => $recordId) {
            insertFixture('contentbuilderng_records', [
                'type' => $type, 'reference_id' => $source['reference'], 'record_id' => (string) $recordId,
                'published' => $index === 2 ? 0 : 1, 'lang_code' => '*',
            ]);
        }
        $query = ['option' => 'com_contentbuilderng', 'view' => 'export', 'id' => $formId, 'format' => 'raw'];
        $all = ['OWNER-PUBLISHED', 'OTHER-PUBLISHED', 'OWNER-UNPUBLISHED'];
        if ($baseline) {
            expectResponse($type . ' vulnerable guest export with permissions and export denied', request($query), 200, $all);
            continue;
        }
        expectResponse($type . ' guest denied, export disabled', request($query), 403);
        expectResponse($type . ' Registered denied, export disabled', request($query, true), 403);
        updateFixture($formId, ['export_xls' => 1]);
        expectResponse($type . ' guest denied, export enabled', request($query), 403);
        expectResponse($type . ' forged preview marker denied', request($query + ['cb_preview_ok' => 1]), 403);
        expectResponse($type . ' invalid signature denied', request($query + ['cb_preview' => 1, 'cb_preview_sig' => 'invalid', 'cb_preview_until' => time() + 300, 'cb_preview_user_id' => $userId]), 403);
        expectResponse($type . ' missing list context', request($query, true), 403);
        $registered = $query + exportLink($formId, true);
        expectResponse($type . ' Registered allowed', request($registered, true), 200, $all);
        expectResponse($type . ' other session denied', request($registered), 403);
        updateFixture($formId, ['config' => permissionConfig(false, false)]);
        expectResponse($type . ' list access alone denied', request($registered, true), 403);
        $legacy = ['permissions_fe' => [2 => ['listaccess' => true, 'api' => true]]];
        updateFixture($formId, ['config' => base64_encode('j:' . json_encode($legacy, JSON_THROW_ON_ERROR))]);
        expectResponse($type . ' existing view without export permission', request($registered, true), 403);
        $listQuery = ['option' => 'com_contentbuilderng', 'view' => 'list', 'id' => $formId];
        $list = request($listQuery, true);
        expectResponse('List still visible without export', $list, 200);
        if (str_contains($list['body'], 'cb_export_context=')) {
            throw new RuntimeException('Unexpected export link without permission');
        }
        updateFixture($formId, ['config' => permissionConfig(false)]);
        $toggle = $db->prepare('UPDATE `' . $prefix . 'contentbuilderng_elements` SET export_include = ? WHERE form_id = ?');
        $toggle->execute([0, $formId]);
        expectResponse('Removed export column', request($registered, true), 403);
        $list = request($listQuery, true);
        if (str_contains($list['body'], 'cb_export_context=') || !str_contains($list['body'], 'fa-lock')) {
            throw new RuntimeException('Missing disabled export button');
        }
        $toggle->execute([1, $formId]);
        updateFixture($formId, ['config' => permissionConfig(false)]);
        $taskQuery = $query;
        unset($taskQuery['view']);
        $taskQuery['task'] = 'export.display';
        expectResponse($type . ' direct task denied', request($taskQuery), 403);

        $api = [
            'option' => 'com_contentbuilderng', 'task' => 'api.display', 'format' => 'json',
            'id' => $formId, 'action' => 'get-unique-values', 'field_reference_id' => $source['field'],
        ];
        foreach ([
            [1, 0, [], ['OWNER-PUBLISHED', 'OWNER-UNPUBLISHED']],
            [1, 0, ['where_field' => $source['field'], 'where' => 'OWNER-PUBLISHED'], ['OWNER-PUBLISHED']],
            [1, 0, ['where_field' => $source['field'], 'where' => 'OTHER-PUBLISHED'], []],
            [0, 1, [], ['OTHER-PUBLISHED', 'OWNER-PUBLISHED']],
            [0, 1, ['where_field' => $source['field'], 'where' => 'OWNER-UNPUBLISHED'], []],
            [1, 1, [], ['OWNER-PUBLISHED']],
        ] as [$ownOnly, $publishedOnly, $filter, $expected]) {
            updateFixture($formId, ['own_only_fe' => $ownOnly, 'published_only' => $publishedOnly]);
            $response = request($api + $filter, true);
            expectResponse($type . ' API unique values', $response, 200);
            $payload = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
            if (($payload['data']['msg'] ?? null) !== $expected) {
                throw new RuntimeException($type . ' API unique values do not match the view filters');
            }
        }

        updateFixture($formId, ['own_only_fe' => 1, 'published_only' => 1]);
        expectResponse($type . ' owner and published filters', request($registered, true), 200, ['OWNER-PUBLISHED'], ['OTHER-PUBLISHED', 'OWNER-UNPUBLISHED']);

        $preview = ['cb_preview' => 1, 'cb_preview_until' => time() + 300, 'cb_preview_actor_id' => $userId, 'cb_preview_actor_name' => $name, 'cb_preview_user_id' => $userId];
        $payload = implode('|', [$formId, $preview['cb_preview_until'], $userId, $name, $userId]);
        $preview['cb_preview_sig'] = hash_hmac('sha256', $payload, $config->secret);
        expectResponse($type . ' signed preview cannot export', request($registered + $preview, true), 403);
        $expired = $preview;
        $expired['cb_preview_until'] = time() - 300;
        $expired['cb_preview_sig'] = hash_hmac('sha256', implode('|', [$formId, $expired['cb_preview_until'], $userId, $name, $userId]), $config->secret);
        expectResponse($type . ' expired preview denied', request($query + $expired), 403);
        updateFixture($formId, ['export_xls' => 0]);
        expectResponse($type . ' signed preview denied, export disabled', request($query + $preview), 403);

        updateFixture($formId, ['export_xls' => 1, 'own_only_fe' => 0, 'published_only' => 0, 'config' => permissionConfig(true)]);
        $public = $query + exportLink($formId, false);
        expectResponse($type . ' public export allowed', request($public), 200, $all);
        updateFixture($formId, ['export_xls' => 0]);
        expectResponse($type . ' public export disabled', request($public), 403);
        updateFixture($formId, ['export_xls' => 1]);
        updateFixture($formId, ['config' => permissionConfig(false)]);
        expectResponse($type . ' existing session permissions refreshed', request($registered, true), 200, $all);
        updateFixture($formId, ['config' => base64_encode('j:{}')]);
        expectResponse($type . ' revoked Registered access denied', request($registered, true), 403);
        if (getenv('JOOMLA_ADMIN_USERNAME') && getenv('JOOMLA_ADMIN_PASSWORD')) {
            if (!isset($adminLoggedIn)) {
                $login = request([], admin: true);
                if (!preg_match('/name="([a-f0-9]{32})" value="1"/', $login['body'], $token)) {
                    throw new RuntimeException('Administrator login form missing');
                }
                $login = request([], post: [
                    'option' => 'com_login', 'task' => 'login', 'username' => getenv('JOOMLA_ADMIN_USERNAME'),
                    'passwd' => getenv('JOOMLA_ADMIN_PASSWORD'), $token[1] => '1',
                ], admin: true);
                expectResponse('Administrator login', $login, 303);
                $adminLoggedIn = true;
            }
            $adminConfig = ['permissions' => [8 => ['listaccess' => true, 'export' => true]]];
            updateFixture($formId, ['config' => base64_encode('j:' . json_encode($adminConfig, JSON_THROW_ON_ERROR))]);
            $editor = request(['option' => 'com_contentbuilderng', 'view' => 'form', 'layout' => 'edit', 'id' => $formId], admin: true);
            expectResponse('View editor', $editor, 200);
            if (!str_contains($editor['body'], 'jform[perms_fe][2][export]')
                || str_contains($editor['body'], 'jform[perms][8][export]')
                || str_contains($editor['body'], 'cb-form-permissions-backend-groups')
                || str_contains($editor['body'], 'cb_export_context=')
            ) {
                throw new RuntimeException('Expected only the frontend Export permission in the view editor');
            }
            echo "PASS Frontend-only export permission and no administrator download\n";
        }
        updateFixture($formId, ['published' => 0]);
        expectResponse($type . ' unpublished form denied', request($query), 403);
    }
    echo "Export security HTTP regression checks passed.\n";
} finally {
    foreach (array_reverse($cleanup) as $row) {
        $db->query('DELETE FROM `' . $prefix . $row['table'] . '` WHERE id = ' . $row['id']);
    }
    if (isset($userId)) {
        $db->query('DELETE FROM `' . $prefix . 'user_usergroup_map` WHERE user_id = ' . $userId);
        $db->query('DELETE FROM `' . $prefix . 'session` WHERE userid = ' . $userId);
        $db->query('DELETE FROM `' . $prefix . 'contentbuilderng_users` WHERE userid = ' . $userId);
        $db->query('DELETE FROM `' . $prefix . 'user_keys` WHERE user_id = "' . $db->real_escape_string($name) . '"');
    }
    if (isset($storageTable)) {
        $db->query('DROP TABLE `' . $storageTable . '`');
    }
    unlink($cookie);
    unlink($guestCookie);
    unlink($adminCookie);
}
