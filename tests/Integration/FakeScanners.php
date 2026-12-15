<?php
/**
 * Fake scanners for integration tests.
 *
 * @package Cokama\SiteAssistant\Tests\Integration
 */

namespace Cokama\SiteAssistant\Tests\Integration;

use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Finding;

final class FakeMalwareScanner {
	public $calls = 0;
	public function core_checksum_batch( array $state, $limit = 300 ) {
		return $this->batch( array() );
	}
	public function core_extra_batch( array $state, $limit = 300 ) {
		return $this->batch( array() );
	}
	public function plugin_checksum_batch( array $state, $limit = 300 ) {
		return $this->batch( array() );
	}
	public function uploads_php_batch( array $state, $limit = 300 ) {
		return $this->batch( array() );
	}
	public function pattern_batch( array $state, $limit = 300 ) {
		++$this->calls;
		return $this->batch( 'pattern', $state );
	}
	public function admins_batch() {
		return $this->batch( array() );
	}
	public function recent_core_batch() {
		return $this->batch( array() );
	}
	private function batch( $kind, array $state = array() ) {
		$findings = array();
		if ( 'pattern' === $kind ) {
			$findings[] = new Finding(
				array(
					'id'        => 'malware_pattern_test',
					'prompt'    => 'malware',
					'severity'  => 'critical',
					'title'     => 'Suspicious code pattern: eval_base64_decode',
					'detail'    => 'The pattern "eval_base64_decode" was found in wp-content/plugins/demo/evil.php on line 3.',
					'evidence'  => 'wp-content/plugins/demo/evil.php:3 (pattern: eval_base64_decode)',
					'fix_steps' => 'Ask your developer to check this file.',
				)
			);
		}
		return array(
			'findings' => $findings,
			'state'    => array(),
			'done'     => true,
			'checked'  => 1,
			'total'    => 1,
		);
	}
}

final class FakeSecurityScanner {
	public $calls = 0;
	public function batch( array $state ) {
		++$this->calls;
		$findings = array(
			new Finding(
				array(
					'id'        => 'security_https',
					'prompt'    => 'security',
					'severity'  => 'critical',
					'title'     => 'HTTPS',
					'detail'    => 'The site address does not use HTTPS, so logins are sent unencrypted.',
					'evidence'  => 'Site URL scheme is not https',
					'fix_steps' => 'Ask your host for a free SSL certificate.',
				)
			),
		);
		return array(
			'findings' => $findings,
			'state'    => array(),
			'done'     => true,
			'checked'  => 1,
			'total'    => 1,
			'step'     => 'Testing security',
		);
	}
}

final class FakeUpdatesScanner {
	public $calls = 0;
	public function run() {
		++$this->calls;
		return array(
			new Finding(
				array(
					'id'        => 'updates_core_7.3',
					'prompt'    => 'updates',
					'severity'  => 'high',
					'title'     => 'WordPress core update available',
					'detail'    => 'WordPress 7.2 is installed and 7.3 is available.',
					'evidence'  => 'core: 7.2 -> 7.3',
					'fix_steps' => 'Take a backup, then update WordPress under Dashboard > Updates.',
				)
			),
		);
	}
}
