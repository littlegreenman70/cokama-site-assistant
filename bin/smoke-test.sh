#!/usr/bin/env bash
# PHP code passed to wp eval is intentionally single-quoted.
# shellcheck disable=SC2016
#
# Smoke test for Cokama Site Assistant.
#
# Usage: bin/smoke-test.sh <php-version>   e.g. bin/smoke-test.sh 7.4
#        bin/smoke-test.sh --local         run against www.cokama.new with WP-CLI
#
# Docker mode starts WordPress + MySQL, activates this plugin, runs all three
# prompts with the deterministic fake AI gateway, checks the debug log, then
# uninstalls with data removal enabled and checks the tables are gone.
#
# Local mode runs the same checks against www.cokama.new with the Mac's own
# WP-CLI and leaves the shared plugin active afterwards.
#
# Options:
#   COKAMA_SA_SMOKE_CORE  WordPress core folder mounted over /usr/src/wordpress
#                         (needed for the PHP 7.4 image to run WordPress 7.2).

set -euo pipefail

LOCAL=0
if [ "${1:-}" = "--local" ]; then
	LOCAL=1
	VERSION="local"
	SITE="${COKAMA_SMOKE_SITE:-/opt/homebrew/var/www/www.cokama.new}"
else
	VERSION="${1:?Usage: bin/smoke-test.sh <--local|php-version>}"
fi

ROOT="${COKAMA_SA_SMOKE_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
KEY="${VERSION//./}"
DB="cokama-sa-smoke-db-${KEY}"
WEB="cokama-sa-smoke-web-${KEY}"
NET="cokama-sa-smoke-net-${KEY}"
PORT="${COKAMA_SA_SMOKE_PORT:-8897}"
PLUGIN="cokama-site-assistant"
DEBUG_OFFSET=0
if [ "${LOCAL}" = "1" ]; then
	WP_PATH="${SITE}"
	if [ -f "${WP_PATH}/wp-content/debug.log" ]; then
		DEBUG_OFFSET="$(wc -c < "${WP_PATH}/wp-content/debug.log" | tr -d ' ')"
	fi
else
	WP_PATH="/var/www/html"
fi

cleanup() {
	if [ "${LOCAL}" = "1" ]; then
		return
	fi
	docker rm -f "${WEB}" >/dev/null 2>&1 || true
	docker rm -f "${DB}" >/dev/null 2>&1 || true
	docker network rm "${NET}" >/dev/null 2>&1 || true
}
trap cleanup EXIT

if [ "${LOCAL}" = "1" ]; then
	wp_cli() {
		php -d memory_limit=512M /opt/homebrew/bin/wp --path="${SITE}" "$@"
	}
	echo "== local: using ${SITE} =="
	wp_cli plugin activate "${PLUGIN}" --quiet >/dev/null 2>&1 || true
else
	echo "== PHP ${VERSION}: starting MySQL and WordPress =="
	docker network create "${NET}" >/dev/null
	docker run -d --name "${DB}" --network "${NET}" \
		-e MYSQL_ROOT_PASSWORD=root \
		-e MYSQL_DATABASE=wordpress \
		mysql:8.0 >/dev/null

	MYSQL_WAIT=0
	until docker exec "${DB}" mysql -uroot -proot -h127.0.0.1 -e 'SELECT 1' >/dev/null 2>&1; do
		MYSQL_WAIT=$((MYSQL_WAIT + 2))
		if [ "${MYSQL_WAIT}" -ge 120 ]; then
			echo "FAIL: MySQL did not accept queries within 120 seconds" >&2
			exit 1
		fi
		sleep 2
	done

	docker run -d --name "${WEB}" --network "${NET}" -p "${PORT}:80" \
		-e WORDPRESS_DB_HOST="${DB}" \
		-e WORDPRESS_DB_USER=root \
		-e WORDPRESS_DB_PASSWORD=root \
		-e WORDPRESS_DB_NAME=wordpress \
		-e WORDPRESS_DEBUG=1 \
		${COKAMA_SA_SMOKE_CORE:+-v "${COKAMA_SA_SMOKE_CORE}:/usr/src/wordpress:ro"} \
		"wordpress:php${VERSION}-apache" >/dev/null

	for _ in $(seq 1 90); do
		if docker exec "${WEB}" test -f "${WP_PATH}/wp-config.php"; then
			break
		fi
		sleep 2
	done

	echo "== PHP ${VERSION}: installing WordPress =="
	wp_cli() {
		docker run --rm --user root --volumes-from "${WEB}" --network "${NET}" \
			-e WORDPRESS_DB_HOST="${DB}" -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=root -e WORDPRESS_DB_NAME=wordpress \
			-e COKAMA_SA_SMOKE=1 \
			--entrypoint wp "wordpress:cli-php${VERSION}" "$@"
	}

	wp_cli core install --allow-root --url="http://localhost:${PORT}" \
		--title="Cokama SA smoke ${VERSION}" \
		--admin_user=admin --admin_password=admin --admin_email=smoke@example.test \
		--skip-email >/dev/null

	wp_cli config set WP_DEBUG true --raw --allow-root >/dev/null
	wp_cli config set WP_DEBUG_LOG true --raw --allow-root >/dev/null
	wp_cli config set COKAMA_SA_FAKE_AI true --raw --allow-root >/dev/null

	echo "== PHP ${VERSION}: copying this plugin =="
	docker exec "${WEB}" mkdir -p "${WP_PATH}/wp-content/plugins/${PLUGIN}"
	tar -C "${ROOT}" \
		--exclude='.git' \
		--exclude='node_modules' \
		--exclude='vendor' \
		--exclude='test-results' \
		--exclude='tests/wordpress' \
		--exclude='tests/e2e/.auth' \
		-cf - . | docker exec -i "${WEB}" tar -xf - -C "${WP_PATH}/wp-content/plugins/${PLUGIN}"

	wp_cli plugin activate "${PLUGIN}" --allow-root >/dev/null
fi

echo "== PHP ${VERSION}: running all three prompts with the fake AI gateway =="
RUN_OUTPUT="$(wp_cli eval --allow-root '
	if ( ! defined( "COKAMA_SA_FAKE_AI" ) ) {
		define( "COKAMA_SA_FAKE_AI", true );
	}
	putenv( "COKAMA_SA_SMOKE=1" );
	$user_id = 1;
	wp_set_current_user( $user_id );
	$config = \Cokama\SiteAssistant\Support\Config::core();
	\Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Disclaimer::accept( $user_id, $config );
	foreach ( array( "malware", "security", "updates" ) as $prompt ) {
		$runner = new \Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Runner( $config );
		$report = $runner->run( $prompt, $user_id );
		if ( is_wp_error( $report ) ) {
			fwrite( STDERR, "FAIL: " . $prompt . ": " . $report->get_error_message() . "\n" );
			exit( 1 );
		}
		if ( empty( $report["id"] ) || ! isset( $report["ai"]["status"] ) || "ok" !== $report["ai"]["status"] ) {
			fwrite( STDERR, "FAIL: " . $prompt . " did not produce an AI-explained report\n" );
			exit( 1 );
		}
		if ( "Fake AI" !== ( isset( $report["ai"]["provider"] ) ? $report["ai"]["provider"] : "" ) ) {
			fwrite( STDERR, "FAIL: " . $prompt . " did not use the fake AI gateway\n" );
			exit( 1 );
		}
		echo $prompt . ":" . (int) $report["id"] . ":" . count( $report["findings"] ) . "\n";
	}
' 2>&1)" || {
	echo "${RUN_OUTPUT}" >&2
	exit 1
}
echo "${RUN_OUTPUT}"

if ! grep -q '^malware:' <<<"${RUN_OUTPUT}" || ! grep -q '^security:' <<<"${RUN_OUTPUT}" || ! grep -q '^updates:' <<<"${RUN_OUTPUT}"; then
	echo "FAIL: expected reports for all three prompts" >&2
	exit 1
fi

echo "== PHP ${VERSION}: checking debug.log =="
if [ "${LOCAL}" = "1" ]; then
	if [ -f "${WP_PATH}/wp-content/debug.log" ]; then
		NEW_LOG="$(tail -c +$((DEBUG_OFFSET + 1)) "${WP_PATH}/wp-content/debug.log" | grep -i cokama || true)"
		if [ -n "${NEW_LOG}" ]; then
			echo "FAIL: debug.log has lines from Cokama plugins" >&2
			echo "${NEW_LOG}" | tail -40 >&2
			exit 1
		fi
	fi
elif docker exec "${WEB}" sh -c "test -f ${WP_PATH}/wp-content/debug.log && grep -qi cokama ${WP_PATH}/wp-content/debug.log"; then
	echo "FAIL: debug.log has lines from Cokama plugins" >&2
	docker exec "${WEB}" grep -i cokama "${WP_PATH}/wp-content/debug.log" | tail -40 >&2
	exit 1
fi

if [ "${LOCAL}" = "1" ]; then
	echo "== local: skipping uninstall (shared site plugin stays active) =="
else
	echo "== PHP ${VERSION}: uninstalling and checking data removal =="
	wp_cli eval --allow-root '
		$settings = get_option( "cokama_sai_settings", array() );
		$settings["remove_on_uninstall"] = true;
		update_option( "cokama_sai_settings", $settings );
	'
	UNINSTALL_LOG="$(wp_cli plugin uninstall "${PLUGIN}" --deactivate --allow-root 2>&1)" || {
		echo "${UNINSTALL_LOG}" >&2
		echo "FAIL: uninstall exited non-zero" >&2
		exit 1
	}
	if grep -qi 'fatal error' <<<"${UNINSTALL_LOG}"; then
		echo "${UNINSTALL_LOG}" >&2
		echo "FAIL: uninstall printed a fatal error" >&2
		exit 1
	fi

	LEFT_TABLES="$(wp_cli eval --allow-root 'global $wpdb; echo (int) count( (array) $wpdb->get_col( $wpdb->prepare( "SHOW TABLES LIKE %s", "%cokama_sai_log%" ) ) ) + (int) count( (array) $wpdb->get_col( $wpdb->prepare( "SHOW TABLES LIKE %s", "%cokama_sai_reports%" ) ) );')"
	if [ "${LEFT_TABLES}" != "0" ]; then
		echo "FAIL: custom tables still exist after uninstall" >&2
		exit 1
	fi
	if wp_cli option get cokama_sai_settings --allow-root >/dev/null 2>&1; then
		echo "FAIL: settings option still exists after uninstall" >&2
		exit 1
	fi
fi

echo "PASS: PHP ${VERSION} smoke test"
