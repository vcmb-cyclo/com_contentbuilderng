#!/usr/bin/env bash

set -euo pipefail

archive="${1:?Usage: scripts/joomla-install-smoke.sh path/to/package.zip}"
joomla_image="${JOOMLA_IMAGE:-joomla:6.2.2-php8.4-apache}"
mysql_image="${MYSQL_IMAGE:-mysql:8.4}"
run_id="${GITHUB_RUN_ID:-local}-$$"
network="cbng-smoke-${run_id}"
db_container="cbng-smoke-db-${run_id}"
web_container="cbng-smoke-web-${run_id}"
container_archive="/tmp/com_contentbuilderng.zip"

cleanup() {
    status=$?

    if [[ "${status}" -ne 0 ]]; then
        echo "::group::MySQL smoke-test logs" >&2
        docker logs "${db_container}" >&2 || true
        echo "::endgroup::" >&2
        echo "::group::Joomla smoke-test logs" >&2
        docker logs "${web_container}" >&2 || true
        echo "::endgroup::" >&2
        docker exec "${web_container}" sh -c '
            for log in /var/www/html/administrator/logs/*; do
                [ -f "${log}" ] || continue
                echo "===== ${log} (last 200 lines)"
                tail -n 200 "${log}"
            done
        ' >&2 || true
    fi

    if [[ "${KEEP_SMOKE_CONTAINERS:-0}" == "1" ]]; then
        echo "Smoke containers kept: ${web_container}, ${db_container}; network: ${network}" >&2
        return "${status}"
    fi

    docker rm -f "${web_container}" "${db_container}" >/dev/null 2>&1 || true
    docker network rm "${network}" >/dev/null 2>&1 || true

    return "${status}"
}
trap cleanup EXIT

docker network create "${network}" >/dev/null

docker run -d \
    --name "${db_container}" \
    --network "${network}" \
    -e MYSQL_DATABASE=joomla \
    -e MYSQL_USER=joomla \
    -e MYSQL_PASSWORD=joomla \
    -e MYSQL_ROOT_PASSWORD=root \
    "${mysql_image}" >/dev/null

mysql_ready=0

for _ in $(seq 1 60); do
    if docker logs "${db_container}" 2>&1 \
        | grep -Fq 'MySQL init process done. Ready for start up.' \
        && docker exec -e MYSQL_PWD=root "${db_container}" mysqladmin ping -uroot --silent >/dev/null 2>&1; then
        mysql_ready=1
        break
    fi
    sleep 2
done

if [[ "${mysql_ready}" -ne 1 ]]; then
    echo "MySQL did not become ready before the smoke-test timeout." >&2
    exit 1
fi

docker run -d \
    --name "${web_container}" \
    --network "${network}" \
    -e JOOMLA_DB_HOST="${db_container}" \
    -e JOOMLA_DB_USER=joomla \
    -e JOOMLA_DB_PASSWORD=joomla \
    -e JOOMLA_DB_NAME=joomla \
    -e JOOMLA_SITE_NAME="ContentBuilder NG Smoke Test" \
    -e JOOMLA_ADMIN_USER="Smoke Administrator" \
    -e JOOMLA_ADMIN_USERNAME=smokeadmin \
    -e JOOMLA_ADMIN_PASSWORD='Smoke-Test-123!' \
    -e JOOMLA_ADMIN_EMAIL=smoke@example.invalid \
    -e JOOMLA_INSTALLATION_DISABLE_LOCALHOST_CHECK=1 \
    "${joomla_image}" >/dev/null

for _ in $(seq 1 90); do
    if docker exec "${web_container}" test -f /var/www/html/configuration.php; then
        break
    fi
    sleep 2
done

docker exec "${web_container}" test -f /var/www/html/configuration.php

for _ in $(seq 1 60); do
    if docker exec "${web_container}" php -r '
        exit(@file_get_contents("http://127.0.0.1/index.php") === false ? 1 : 0);
    '; then
        break
    fi
    sleep 2
done

docker exec "${web_container}" php -r '
    exit(@file_get_contents("http://127.0.0.1/index.php") === false ? 1 : 0);
'

table_prefix="$(
    docker exec "${web_container}" php -r '
        require "/var/www/html/configuration.php";
        $config = new JConfig();
        echo $config->dbprefix;
    '
)"

# Exercise installation and update without Joomla's Backward Compatibility plugin.
docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
    -e "UPDATE \`${table_prefix}extensions\` SET enabled = 0 WHERE type = 'plugin' AND folder = 'behaviour' AND element = 'compat6';"

check_compat_disabled() {
    local enabled_count
    enabled_count="$(
        docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
            -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND folder = 'behaviour' AND element = 'compat6' AND enabled = 1;"
    )"

    if [[ "${enabled_count}" -ne 0 ]]; then
        echo "Joomla's Backward Compatibility plugin is enabled." >&2
        exit 1
    fi
}

check_compat_disabled

docker cp "${archive}" "${web_container}:${container_archive}" >/dev/null
for target in /var/www/html/administrator/components /var/www/html/components /var/www/html/media /var/www/html/plugins; do
    docker exec --user www-data "${web_container}" test -w "${target}"
done

docker exec --user www-data -e HTTP_HOST=localhost "${web_container}" php /var/www/html/cli/joomla.php extension:install \
    --path="${container_archive}" \
    --live-site=http://localhost \
    --quiet \
    --no-interaction

component_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'component' AND element = 'com_contentbuilderng';"
)"

if [[ "${component_count}" -ne 1 ]]; then
    echo "ContentBuilder NG component registration was not found." >&2
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT extension_id, type, element, name FROM \`${table_prefix}extensions\` WHERE element LIKE '%contentbuilder%' OR name LIKE '%ContentBuilder%';" >&2
    exit 1
fi

table_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '%contentbuilderng%';"
)"

if [[ "${table_count}" -lt 10 ]]; then
    echo "ContentBuilder NG tables were not installed correctly: ${table_count} found." >&2
    exit 1
fi

plugin_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND (element LIKE 'contentbuilderng_%' OR folder LIKE 'contentbuilderng_%');"
)"

if [[ "${plugin_count}" -lt 5 ]]; then
    echo "ContentBuilder NG plugins were not installed correctly: ${plugin_count} found." >&2
    exit 1
fi

# Exercise the update path and one supported historical table rename.
# Reproduce the comment-only SQL marker left behind by the previous stable package.
superseded_marker="/var/www/html/administrator/components/com_contentbuilderng/sql/updates/mysql/6.1.22.sql"
docker exec --user www-data "${web_container}" php -r '
    if (file_put_contents($argv[1], "-- Superseded comment-only release marker.\n") === false) {
        exit(1);
    }
' "${superseded_marker}"
docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -ujoomla joomla \
    -e "RENAME TABLE \`${table_prefix}contentbuilderng_list_states\` TO \`${table_prefix}contentbuilder_list_states\`;"
docker exec --user www-data -e HTTP_HOST=localhost "${web_container}" php /var/www/html/cli/joomla.php extension:install \
    --path="${container_archive}" \
    --live-site=http://localhost \
    --quiet \
    --no-interaction
check_compat_disabled

migrated_table_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '${table_prefix}contentbuilderng_list_states';"
)"
legacy_table_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '${table_prefix}contentbuilder_list_states';"
)"

if [[ "${migrated_table_count}" -ne 1 || "${legacy_table_count}" -ne 0 ]]; then
    echo "Historical table migration failed during the update test." >&2
    exit 1
fi

docker exec --user www-data "${web_container}" test ! -e "${superseded_marker}"

canonical_manifest="/var/www/html/administrator/components/com_contentbuilderng/contentbuilderng.xml"
docker exec --user www-data "${web_container}" test -r "${canonical_manifest}"

database_audit="$(
    docker exec --user www-data -e HTTP_HOST=localhost "${web_container}" \
        php /var/www/html/cli/joomla.php maintenance:database \
        --live-site=http://localhost \
        --no-interaction 2>&1
)"
printf '%s\n' "${database_audit}"

manifest_version="$(
    docker exec "${web_container}" php -r '
        $manifest = simplexml_load_file("/var/www/html/administrator/components/com_contentbuilderng/contentbuilderng.xml");
        echo (string) $manifest->version;
    '
)"
schema_version="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT s.version_id FROM \`${table_prefix}schemas\` AS s INNER JOIN \`${table_prefix}extensions\` AS e ON e.extension_id = s.extension_id WHERE e.type = 'component' AND e.element = 'com_contentbuilderng';"
)"

php "$(dirname "${BASH_SOURCE[0]}")/check-schema-version.php" "${manifest_version}" "${schema_version}"

if ! grep -Fq 'All database table structures are up to date.' <<< "${database_audit}"; then
    echo "Joomla database maintenance reported an extension schema problem." >&2
    exit 1
fi

if grep -Fq 'Warning:' <<< "${database_audit}"; then
    echo "Joomla database maintenance emitted a PHP warning." >&2
    exit 1
fi

docker exec "${web_container}" php -r '
    $response = file_get_contents(
        "http://127.0.0.1/index.php",
        false,
        stream_context_create(["http" => ["ignore_errors" => true]])
    );
    $status = $http_response_header[0] ?? "";
    if ($response === false || !preg_match("~^HTTP/\\S+ 200(?: |$)~", $status)) {
        fwrite(STDERR, "Frontend did not respond with HTTP 200 after update: {$status}\n");
        exit(1);
    }
'

api_response="$(
    docker exec "${web_container}" php -r '
        $url = "http://127.0.0.1/index.php?option=com_contentbuilderng&task=api.display&id=999999&format=json";
        $context = stream_context_create(["http" => ["ignore_errors" => true]]);
        $response = file_get_contents($url, false, $context);
        if ($response === false) {
            exit(1);
        }
        echo $response;
    '
)"

docker exec "${web_container}" php -r '
    $payload = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
    if (!array_key_exists("success", $payload) || !array_key_exists("data", $payload)) {
        fwrite(STDERR, "Unexpected API response shape.\n");
        exit(1);
    }
' "${api_response}"

docker cp scripts/joomla-export-security.php "${web_container}:/tmp/cbng-export-security.php" >/dev/null
docker exec --user www-data "${web_container}" php /tmp/cbng-export-security.php

docker cp scripts/joomla-form-assets.php "${web_container}:/tmp/cbng-form-assets.php" >/dev/null
docker exec --user www-data "${web_container}" php /tmp/cbng-form-assets.php
docker cp scripts/joomla-trash-actions.php "${web_container}:/tmp/cbng-trash-actions.php" >/dev/null
docker exec --user www-data "${web_container}" php /tmp/cbng-trash-actions.php
docker cp scripts/joomla-category-transfer.php "${web_container}:/tmp/cbng-category-transfer.php" >/dev/null
docker exec --user www-data "${web_container}" php /tmp/cbng-category-transfer.php

docker cp scripts/joomla-wizard-fields.php "${web_container}:/tmp/cbng-wizard-fields.php" >/dev/null
docker exec --user www-data "${web_container}" php /tmp/cbng-wizard-fields.php

docker cp scripts/joomla-mcp-writes.php "${web_container}:/tmp/cbng-mcp-writes.php" >/dev/null
docker exec --user www-data "${web_container}" php /tmp/cbng-mcp-writes.php

echo "Joomla installation, update, migration, database maintenance, API and export security smoke tests passed."
