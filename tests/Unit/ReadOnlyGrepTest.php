<?php
/**
 * Proves the engine source is read-only by grepping for forbidden calls.
 *
 * @package Cokama\SiteAssistant\Tests\Unit
 */

namespace Cokama\SiteAssistant\Tests\Unit;

final class ReadOnlyGrepTest extends UnitTestCase {

	/** @return array<int,string> */
	private function php_files() {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/cokama-site-assistant.php' );
		try {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS )
			);
			foreach ( $iterator as $file ) {
				if ( $file->isFile() && '.php' === substr( $file->getFilename(), -4 ) ) {
					$files[] = $file->getPathname();
				}
			}
		} catch ( \Exception $e ) {
			$this->fail( 'Could not list src/: ' . $e->getMessage() );
		}
		return array_merge( $files, self::shipped_core_files() );
	}

	/**
	 * The shared engine files the free zip ships (Pro-only parts are left out).
	 *
	 * @return array<int,string>
	 */
	public static function shipped_core_files() {
		$root = dirname( __DIR__, 2 );
		$lib  = $root . '/vendor-prefixed/cokama/site-assistant-core/src/';
		if ( ! is_dir( $lib ) ) {
			return array();
		}
		$excludes = array();
		foreach ( (array) file( $root . '/bin/free-core-excludes.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line && '#' !== $line[0] ) {
				$excludes[] = $line;
			}
		}
		$files    = array();
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $lib, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || '.php' !== substr( $file->getFilename(), -4 ) ) {
				continue;
			}
			$relative = substr( $file->getPathname(), strlen( $lib ) );
			$skip     = false;
			foreach ( $excludes as $exclude ) {
				if ( 0 === strpos( $relative, $exclude ) ) {
					$skip = true;
					break;
				}
			}
			if ( ! $skip ) {
				$files[] = $file->getPathname();
			}
		}
		return $files;
	}

	public function test_shipped_engine_is_present_and_has_no_pro_parts() {
		$files = array_map(
			static function ( $path ) {
				return str_replace( '\\', '/', $path );
			},
			self::shipped_core_files()
		);
		$this->assertNotEmpty( $files, 'Run composer install so vendor-prefixed/ holds the shared engine.' );
		$joined = implode( "\n", $files );
		$this->assertStringContainsString( '/Runner.php', $joined );
		foreach ( array( '/Chat/', '/Proposals/', '/Abilities/', '/Seo/', 'PromptExecutor.php', 'BatchRunner.php', '/Prompts/Library.php' ) as $pro ) {
			$this->assertStringNotContainsString( $pro, $joined );
		}
		foreach ( self::shipped_core_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			$this->assertDoesNotMatchRegularExpression( '/\\\\(?:Chat|Proposals|Abilities|Seo)\\\\|PromptExecutor|BatchRunner|Prompts\\\\Library/', $contents, basename( $file ) . ' refers to a Pro-only class.' );
		}
	}

	public function test_no_forbidden_write_or_update_calls_in_source() {
		$forbidden = array(
			'wp_update_post',
			'wp_insert_post',
			'wp_delete_post',
			'wp_delete_user',
			'wp_update_user',
			'wp_insert_user',
			'wp_create_user',
			'Plugin_Upgrader',
			'Theme_Upgrader',
			'WP_Upgrader',
			'file_put_contents',
			'move_uploaded_file',
			'wp_safe_remote_post',
			'wp_remote_post',
			'install_plugin',
			'delete_plugin',
			'activate_plugin',
			'deactivate_plugin',
			'unlink',
			'rename(',
			'copy(',
		);
		$hits = array();
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			foreach ( $forbidden as $needle ) {
				if ( false !== strpos( $contents, $needle ) ) {
					$hits[] = basename( $file ) . ': ' . $needle;
				}
			}
		}
		$this->assertSame( array(), $hits );
	}

	public function test_user_meta_writes_are_only_our_own_keys() {
		$allowed_files = array( 'Disclaimer.php', 'Admin.php' );
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			if ( ! preg_match_all( '/\b(?:update|delete)_user_meta\b/', $contents, $matches ) ) {
				continue;
			}
			$this->assertContains( basename( $file ), $allowed_files );
			if ( 'Disclaimer.php' === basename( $file ) ) {
				$this->assertStringContainsString( 'self::meta_key( $config )', $contents );
			}
			if ( 'Admin.php' === basename( $file ) ) {
				$this->assertStringContainsString( 'cokama_sai_pro_dismissed', $contents );
			}
		}
	}

	public function test_database_writes_are_only_to_own_tables() {
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			$base     = basename( $file );
			if ( preg_match( '/\$wpdb->(?:insert|update|delete)\s*\(/', $contents ) ) {
				$this->assertContains( $base, array( 'Log.php', 'Reports.php' ) );
			}
			if ( preg_match( '/\$wpdb->query\s*\(/', $contents ) ) {
				if ( false === strpos( $contents, '$wpdb->prepare(' ) ) {
					$this->fail( $base . ' runs an unprepared query.' );
				}
			}
		}
	}

	public function test_no_shell_or_eval_calls_in_engine_source() {
		foreach ( $this->php_files() as $file ) {
			if ( 'patterns.php' === basename( $file ) ) {
				continue;
			}
			$contents = (string) file_get_contents( $file );
			foreach ( array( 'shell_exec(', 'passthru(', 'proc_open(', 'popen(', 'eval(', 'create_function(' ) as $needle ) {
				$this->assertFalse( false !== strpos( $contents, $needle ), basename( $file ) . ' contains ' . $needle );
			}
		}
	}

	public function test_free_source_registers_no_abilities_chat_or_pro_tables() {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/cokama-site-assistant.php', $root . '/uninstall.php' );
		$iter  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iter as $file ) {
			if ( $file->isFile() && '.php' === substr( $file->getFilename(), -4 ) ) {
				$files[] = $file->getPathname();
			}
		}
		foreach ( $files as $file ) {
			$contents = (string) file_get_contents( $file );
			foreach ( array( 'wp_register_ability', 'register_rest_route', '_chats', '_proposals', '\\Chat\\', '\\Proposals\\', '\\Abilities\\', 'PromptExecutor', 'BatchRunner' ) as $needle ) {
				$this->assertStringNotContainsString( $needle, $contents, basename( $file ) . ' contains ' . $needle );
			}
		}
	}
}
