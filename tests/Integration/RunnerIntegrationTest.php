<?php
/**
 * Integration tests: full runs of all three prompts with FakeAiGateway.
 *
 * @package Cokama\SiteAssistant\Tests\Integration
 */

namespace Cokama\SiteAssistant\Tests\Integration;

use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Ai\FakeAiGateway;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Ai\UsageMeter;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Disclaimer;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Runner;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Settings;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Storage\Log;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Storage\Reports;
use Cokama\SiteAssistant\Plugin;
use Cokama\SiteAssistant\Support\Config;

require_once __DIR__ . '/FakeScanners.php';

final class RunnerIntegrationTest extends \WP_UnitTestCase {

	/** @var int */
	private $admin_id;

	/** @var FakeMalwareScanner */
	private $malware;

	/** @var FakeSecurityScanner */
	private $security;

	/** @var FakeUpdatesScanner */
	private $updates;

	/** @var FakeAiGateway */
	private $gateway;

	public function setUp(): void {
		parent::setUp();
		Plugin::activate();
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
		Disclaimer::accept( $this->admin_id, Config::core() );
		$this->malware  = new FakeMalwareScanner();
		$this->security = new FakeSecurityScanner();
		$this->updates  = new FakeUpdatesScanner();
		$this->gateway  = new FakeAiGateway( true );
		delete_option( 'cokama_sai_settings' );
		delete_option( 'cokama_sai_paused' );
	}

	public function tearDown(): void {
		Plugin::deactivate();
		parent::tearDown();
	}

	private function runner( array $extra = array() ) {
		return new Runner(
			Config::core(),
			array_merge(
				array(
					'gateway'   => $this->gateway,
					'malware'   => $this->malware,
					'security'  => $this->security,
					'updates'   => $this->updates,
					'abspath'   => '/var/www/site/',
					'token'     => 'testtok' . wp_rand( 1000, 9999 ),
				),
				$extra
			)
		);
	}

	public function test_all_three_prompts_run_with_fake_ai_and_are_logged() {
		$expected = array(
			'malware'  => array( 'critical', 'Suspicious code pattern: eval_base64_decode' ),
			'security' => array( 'critical', 'HTTPS' ),
			'updates'  => array( 'high', 'WordPress core update available' ),
		);
		$log      = new Log( Config::core() );
		$meter    = new UsageMeter( Config::core() );
		foreach ( $expected as $prompt => $check ) {
			$report = $this->runner()->run( $prompt, $this->admin_id );
			$this->assertIsArray( $report, $prompt . ' should finish' );
			$this->assertSame( $prompt, $report['prompt'] );
			$this->assertSame( 'ok', $report['ai']['status'] );
			$this->assertSame( 'This is a test summary of the check results.', $report['summary'] );
			$this->assertNotEmpty( $report['findings'] );
			$this->assertSame( $check[0], $report['findings'][0]['severity'] );
			$this->assertSame( $check[1], $report['findings'][0]['title'] );
			$this->assertTrue( $report['findings'][0]['ai'], $prompt . ' should have AI explanation' );
			$this->assertStringContainsString( 'Plain explanation for ' . $report['findings'][0]['id'], $report['findings'][0]['plain_explanation'] );
			$this->assertGreaterThan( 0, (int) $report['id'] );
		}
		$this->assertCount( 3, $this->gateway->calls );
		$this->assertGreaterThan( 0, $meter->used_tokens() );
		$this->assertSame( 3, $log->count() );
		$rows = $log->page( 10, 1 );
		$this->assertCount( 3, $rows );
		$this->assertSame( 'ok', $rows[0]['status'] );
		$this->assertSame( 'Fake AI', $rows[0]['provider'] );
	}

	public function test_ai_payload_contains_no_email_ip_absolute_path_or_secret() {
		$report = $this->runner()->run( 'security', $this->admin_id );
		$this->assertIsArray( $report );
		$this->assertCount( 1, $this->gateway->calls );
		$payload = $this->gateway->calls[0]['payload'];
		$this->assertStringContainsString( 'security_https', $payload );
		$this->assertStringContainsString( '<findings_data>', $payload );
		$this->assertStringNotContainsString( '/var/www/site/', $payload );
		$this->assertStringNotContainsString( 'admin@example.com', $payload );
		$this->assertStringNotContainsString( '127.0.0.1', $payload );
	}

	public function test_checks_still_run_without_ai_and_report_has_builtin_text() {
		$this->gateway = FakeAiGateway::unavailable();
		$report        = $this->runner()->run( 'malware', $this->admin_id );
		$this->assertIsArray( $report );
		$this->assertSame( 'no_provider', $report['ai']['status'] );
		$this->assertStringContainsString( 'Settings > Connectors', $report['ai']['message'] );
		$this->assertNotEmpty( $report['findings'] );
		$this->assertFalse( $report['findings'][0]['ai'] );
		$this->assertSame( $report['findings'][0]['detail'], $report['findings'][0]['plain_explanation'] );
		$this->assertSame( array(), $this->gateway->calls );
	}

	public function test_spending_cap_stops_ai_but_not_checks() {
		Settings::save( Config::core(), array( 'monthly_cap_tokens' => 0 ) );
		$report = $this->runner()->run( 'updates', $this->admin_id );
		$this->assertIsArray( $report );
		$this->assertSame( 'capped', $report['ai']['status'] );
		$this->assertNotEmpty( $report['findings'] );
		$this->assertSame( array(), $this->gateway->calls );
		$this->assertSame( 1, $this->updates->calls );
	}

	public function test_invalid_reply_is_retried_once_then_falls_back() {
		$this->gateway = FakeAiGateway::invalid();
		$report        = $this->runner()->run( 'security', $this->admin_id );
		$this->assertIsArray( $report );
		$this->assertSame( 'failed', $report['ai']['status'] );
		$this->assertCount( 2, $this->gateway->calls );
		$this->assertNotEmpty( $report['findings'] );
		$this->assertFalse( $report['findings'][0]['ai'] );
		$this->assertStringContainsString( 'AI explanation not available', $report['ai']['message'] );
	}

	public function test_failed_ai_call_falls_back_without_retry() {
		$this->gateway = FakeAiGateway::failing( 'Quota exceeded' );
		$report        = $this->runner()->run( 'security', $this->admin_id );
		$this->assertSame( 'failed', $report['ai']['status'] );
		$this->assertCount( 1, $this->gateway->calls );
		$this->assertStringContainsString( 'Quota exceeded', $report['ai']['message'] );
	}

	public function test_gates_block_run_until_disclaimer_accepted_and_when_paused() {
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$blocked = $this->runner()->start( 'security', $other );
		$this->assertWPError( $blocked );
		$this->assertSame( 'disclaimer', $blocked->get_error_code() );

		Settings::set_paused( Config::core(), true );
		$paused = $this->runner()->start( 'security', $this->admin_id );
		$this->assertWPError( $paused );
		$this->assertSame( 'paused', $paused->get_error_code() );

		Settings::set_paused( Config::core(), false );
		Disclaimer::accept( $other, Config::core() );
		$started = $this->runner()->start( 'security', $other );
		$this->assertIsArray( $started );
		$this->assertArrayHasKey( 'token', $started );
	}

	public function test_reports_keep_last_twenty_per_prompt() {
		$reports = new Reports( Config::core() );
		$config  = Config::core();
		for ( $i = 0; $i < 22; $i++ ) {
			$reports->save(
				array(
					'prompt'   => 'security',
					'created'  => 1700000000 + $i,
					'summary'  => 'Run ' . $i,
					'findings' => array(),
				),
				$this->admin_id
			);
			$reports->save(
				array(
					'prompt'   => 'updates',
					'created'  => 1700000000 + $i,
					'summary'  => 'Other ' . $i,
					'findings' => array(),
				),
				$this->admin_id
			);
		}
		$list = $reports->list_reports( 'security', 100 );
		$this->assertCount( 20, $list );
		$other = $reports->list_reports( 'updates', 100 );
		$this->assertCount( 20, $other );
	}

	public function test_log_cleanup_keeps_recent_and_deletes_old_rows() {
		$log = new Log( Config::core() );
		$log->insert(
			array(
				'time'    => gmdate( 'Y-m-d H:i:s', time() - ( 100 * 86400 ) ),
				'user_id' => $this->admin_id,
				'prompt'  => 'security',
				'status'  => 'ok',
			)
		);
		$log->insert(
			array(
				'time'    => gmdate( 'Y-m-d H:i:s' ),
				'user_id' => $this->admin_id,
				'prompt'  => 'security',
				'status'  => 'ok',
			)
		);
		$log->cleanup( 90 );
		$this->assertSame( 1, $log->count() );
	}
}
