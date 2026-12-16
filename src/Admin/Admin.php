<?php
/**
 * Admin screens, tabs and handlers for Cokama Site Assistant.
 *
 * @package Cokama\SiteAssistant\Admin
 */

namespace Cokama\SiteAssistant\Admin;

use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Ai\ProviderStatus;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Ai\UsageMeter;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Config as CoreConfig;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Disclaimer;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Prompts\Catalog;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Runner;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Settings;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Storage\Log;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Storage\Reports;
use Cokama\SiteAssistant\Support\Config;
use Cokama\SiteAssistant\Vendor\Cokama\Core\Core;

/**
 * Renders the Security, Reports, Log and Settings tabs and handles requests.
 */
final class Admin {

	/**
	 * Tools core.
	 *
	 * @var Core
	 */
	private $core;

	/**
	 * Core config.
	 *
	 * @var CoreConfig
	 */
	private $config;

	/**
	 * @param Core $core Tools core instance.
	 */
	public function __construct( Core $core ) {
		$this->core   = $core;
		$this->config = Config::core();
	}

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_cokama_sai_disclaimer', array( $this, 'handle_disclaimer' ) );
		add_action( 'admin_post_cokama_sai_settings', array( $this, 'handle_settings' ) );
		add_action( 'admin_post_cokama_sai_pause', array( $this, 'handle_pause' ) );
		add_action( 'wp_ajax_cokama_sai_run_start', array( $this, 'ajax_run_start' ) );
		add_action( 'wp_ajax_cokama_sai_run_step', array( $this, 'ajax_run_step' ) );
		add_action( 'wp_ajax_cokama_sai_dismiss_pro', array( $this, 'ajax_dismiss_pro' ) );
	}

	/**
	 * Register the submenu under Cokama Tools.
	 *
	 * @return void
	 */
	public function menu() {
		if ( self::pro_active() ) {
			// Pro includes everything here: keep the old address working, but out of the menu.
			add_submenu_page(
				'',
				__( 'Cokama Site Assistant', 'cokama-site-assistant' ),
				__( 'Site Assistant', 'cokama-site-assistant' ),
				Config::capability(),
				COKAMA_SAI_SLUG,
				array( $this, 'render_step_aside' )
			);
			return;
		}
		$this->core->menu()->add_submenu(
			__( 'Cokama Site Assistant', 'cokama-site-assistant' ),
			__( 'Site Assistant', 'cokama-site-assistant' ),
			COKAMA_SAI_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Whether Cokama Site Assistant Pro is active (it includes everything in the free plugin).
	 *
	 * @return bool
	 */
	public static function pro_active() {
		/**
		 * Filter whether the free plugin should step aside for Pro.
		 *
		 * @param bool $active Whether Pro is active.
		 */
		return (bool) apply_filters( 'cokama_sai_pro_active', defined( 'COKAMA_SAP_VERSION' ) );
	}

	/**
	 * The only screen left when Pro is active.
	 *
	 * @return void
	 */
	public function render_step_aside() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to use the Site Assistant on this site.', 'cokama-site-assistant' ) );
		}
		echo '<div class="wrap cokama-sai-step-aside">';
		echo '<h1>' . esc_html__( 'Cokama Site Assistant', 'cokama-site-assistant' ) . '</h1>';
		echo '<p>' . esc_html__( 'Cokama Site Assistant Pro is active and includes everything here.', 'cokama-site-assistant' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=cokama-site-assistant-pro' ) ) . '">' . esc_html__( 'Open Site Assistant Pro', 'cokama-site-assistant' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Screen assets.
	 *
	 * @param string $hook Screen hook.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( ! $this->core->is_our_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'cokama-sai-admin', COKAMA_SAI_URL . 'assets/css/admin.css', array(), COKAMA_SAI_VERSION );
		wp_enqueue_script( 'cokama-sai-admin', COKAMA_SAI_URL . 'assets/js/admin.js', array(), COKAMA_SAI_VERSION, true );
		wp_localize_script(
			'cokama-sai-admin',
			'cokamaSaiAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'runNonce' => wp_create_nonce( 'cokama_sai_run' ),
				'proNonce' => wp_create_nonce( 'cokama_sai_pro' ),
				'tabNonce' => wp_create_nonce( 'cokama_sai_tab' ),
				'baseUrl'  => admin_url( 'admin.php' ),
				'slug'     => COKAMA_SAI_SLUG,
				'strings'  => array(
					'starting'     => __( 'Starting…', 'cokama-site-assistant' ),
					'finishing'    => __( 'Finishing…', 'cokama-site-assistant' ),
					'error'        => __( 'The check could not finish. Please try again.', 'cokama-site-assistant' ),
					/* translators: 1: step label, 2: items checked, 3: total items */
					'progress'     => __( '%1$s: %2$d / %3$d', 'cokama-site-assistant' ),
					'run'          => __( 'Run', 'cokama-site-assistant' ),
					'proDismissed' => __( 'Dismissed', 'cokama-site-assistant' ),
				),
			)
		);
	}

	/**
	 * Route and render the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to use the Site Assistant on this site.', 'cokama-site-assistant' ) );
		}
		$print_id = filter_input( INPUT_GET, 'cokama_sai_print', FILTER_SANITIZE_NUMBER_INT );
		if ( null !== $print_id && false !== $print_id ) {
			$this->render_print( absint( $print_id ) );
			return;
		}

		$tabs = array(
			'security' => __( 'Security', 'cokama-site-assistant' ),
			'reports'  => __( 'Reports', 'cokama-site-assistant' ),
			'log'      => __( 'Log', 'cokama-site-assistant' ),
			'settings' => __( 'Settings', 'cokama-site-assistant' ),
		);

		$this->core->page()->render(
			array(
				'title'   => __( 'Site Assistant', 'cokama-site-assistant' ),
				'version' => COKAMA_SAI_VERSION,
				'tagline' => __( 'Three read-only checks, explained in plain English by your own AI provider.', 'cokama-site-assistant' ),
				'tabs'    => $tabs,
			),
			function ( $active ) {
				$this->render_disclaimer_banner();
				if ( ! Disclaimer::is_accepted( get_current_user_id(), $this->config ) ) {
					$this->render_gate();
				}
				if ( 'reports' === $active ) {
					$this->render_reports_tab();
				} elseif ( 'log' === $active ) {
					$this->render_log_tab();
				} elseif ( 'settings' === $active ) {
					$this->render_settings_tab();
				} else {
					$this->render_security_tab();
				}
			}
		);
	}

	/**
	 * Fixed short disclaimer banner shown on every tab.
	 *
	 * @return void
	 */
	private function render_disclaimer_banner() {
		echo '<div class="cokama-sai-disclaimer" role="note">';
		echo '<p>' . esc_html( Disclaimer::short_text( $this->config ) ) . '</p>';
		echo '<details class="cokama-sai-disclaimer__full"><summary>' . esc_html__( 'Read the full disclaimer', 'cokama-site-assistant' ) . '</summary>';
		echo '<p>' . esc_html( Disclaimer::full_text( $this->config ) ) . '</p></details>';
		echo '</div>';
	}

	/**
	 * First-use acceptance gate for each administrator.
	 *
	 * @return void
	 */
	private function render_gate() {
		echo '<section class="cokama-sai-gate" id="cokama-sai-gate" aria-labelledby="cokama-sai-gate-title">';
		echo '<h2 id="cokama-sai-gate-title">' . esc_html__( 'Before you start', 'cokama-site-assistant' ) . '</h2>';
		echo '<p>' . esc_html( Disclaimer::full_text( $this->config ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cokama_sai_disclaimer" />';
		wp_nonce_field( 'cokama_sai_disclaimer' );
		echo '<label class="cokama-sai-gate__check"><input type="checkbox" name="accept" value="1" required /> ' . esc_html__( 'I\'ve read this and accept the risk', 'cokama-site-assistant' ) . '</label>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Accept and continue', 'cokama-site-assistant' ) . '</button></p>';
		echo '</form>';
		if ( Settings::is_disabled( $this->config ) ) {
			echo '<p class="cokama-sai-notice cokama-sai-notice--warning">' . esc_html__( 'The assistant is paused or switched off, so checks cannot run until it is turned back on.', 'cokama-site-assistant' ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * Security tab: three cards, run buttons and latest report view.
	 *
	 * @return void
	 */
	private function render_security_tab() {
		$reports  = new Reports( $this->config );
		$accepted = Disclaimer::is_accepted( get_current_user_id(), $this->config );
		$disabled = Settings::is_disabled( $this->config );

		if ( $disabled ) {
			echo '<div class="cokama-sai-notice cokama-sai-notice--warning" role="status">';
			if ( $this->config->is_constant_disabled() ) {
				echo esc_html__( 'The assistant is switched off by COKAMA_SA_DISABLED in wp-config.php. Checks cannot run.', 'cokama-site-assistant' );
			} else {
				echo esc_html__( 'The assistant is paused. Turn it back on in Settings. Checks cannot run.', 'cokama-site-assistant' );
			}
			echo '</div>';
		}

		$report_id = absint( (string) filter_input( INPUT_GET, 'report', FILTER_SANITIZE_NUMBER_INT ) );
		if ( $report_id > 0 ) {
			$report = $reports->get( $report_id );
			if ( is_array( $report ) ) {
				$this->render_report( $report, false );
			}
		}

		echo '<div class="iwt-card-grid cokama-sai-cards">';
		foreach ( Catalog::all( $this->config ) as $id => $prompt ) {
			$latest = $reports->latest_for_prompt( $id );
			echo '<article class="iwt-card cokama-sai-card" data-prompt="' . esc_attr( $id ) . '">';
			echo '<h2 class="iwt-card__title">' . esc_html( $prompt['title'] ) . '</h2>';
			echo '<p class="iwt-card__desc">' . esc_html( $prompt['description'] ) . '</p>';
			echo '<p class="cokama-sai-card__last">' . esc_html( $this->last_run_text( $latest ) ) . '</p>';
			echo '<div class="cokama-sai-inline-disclaimer">' . esc_html( Disclaimer::short_text( $this->config ) ) . '</div>';
			echo '<button type="button" class="button button-primary cokama-sai-run" data-cokama-sai-run="' . esc_attr( $id ) . '"' . disabled( ! $accepted || $disabled, true, false ) . '>' . esc_html__( 'Run', 'cokama-site-assistant' ) . ' <span class="screen-reader-text">' . esc_html( $prompt['title'] ) . '</span></button>';
			echo '<div class="cokama-sai-progress" data-progress-for="' . esc_attr( $id ) . '" hidden>';
			echo '<div class="iwt-progress__row"><span class="cokama-sai-progress__label" role="status" aria-live="polite"></span></div>';
			echo '<div class="iwt-progress__track"><div class="iwt-progress__bar" style="width:0%"></div></div>';
			echo '<p class="cokama-sai-progress__error" role="alert" hidden></p>';
			echo '</div>';
			echo '</article>';
		}
		echo '</div>';

		$this->render_upsell();
	}

	/**
	 * Single dismissible Pro text line, per user forever.
	 *
	 * @return void
	 */
	private function render_upsell() {
		$user_id = get_current_user_id();
		if ( get_user_meta( $user_id, 'cokama_sai_pro_dismissed', true ) ) {
			return;
		}
		echo '<p class="cokama-sai-upsell" id="cokama-sai-upsell">';
		echo '<a href="' . esc_url( 'https://cokama.com/plugins/cokama-site-assistant/' ) . '" rel="noopener noreferrer">' . esc_html__( 'Chat, SEO, content and more ready-made prompts are in Cokama Site Assistant Pro →', 'cokama-site-assistant' ) . '</a> ';
		echo '<button type="button" class="button-link cokama-sai-dismiss-pro" data-cokama-sai-dismiss-pro="1">' . esc_html__( 'Dismiss', 'cokama-site-assistant' ) . '</button>';
		echo '</p>';
	}

	/**
	 * "Last run" one-liner for a card.
	 *
	 * @param array<string,mixed>|null $report Latest report.
	 * @return string
	 */
	private function last_run_text( $report ) {
		if ( ! is_array( $report ) ) {
			return __( 'Last run: never', 'cokama-site-assistant' );
		}
		$counts  = isset( $report['counts'] ) && is_array( $report['counts'] ) ? $report['counts'] : array();
		$urgent  = isset( $counts['critical'] ) ? (int) $counts['critical'] : 0;
		$look    = ( isset( $counts['high'] ) ? (int) $counts['high'] : 0 ) + ( isset( $counts['medium'] ) ? (int) $counts['medium'] : 0 ) + ( isset( $counts['low'] ) ? (int) $counts['low'] : 0 );
		$created = isset( $report['created'] ) ? (int) $report['created'] : 0;
		$date    = $created > 0 ? wp_date( get_option( 'date_format' ), $created ) . ' ' . wp_date( get_option( 'time_format' ), $created ) : '';
		return sprintf(
			/* translators: 1: date, 2: urgent count, 3: other count */
			__( 'Last run: %1$s, %2$d urgent, %3$d to look at', 'cokama-site-assistant' ),
			$date,
			$urgent,
			$look
		);
	}

	/**
	 * Report markup used both in the Security tab and in the print view.
	 *
	 * @param array<string,mixed> $report   Report.
	 * @param bool                $is_print Print view.
	 * @return void
	 */
	private function render_report( array $report, $is_print ) {
		$id         = isset( $report['id'] ) ? (int) $report['id'] : 0;
		$prompt     = isset( $report['prompt'] ) ? (string) $report['prompt'] : '';
		$title      = isset( $report['prompt_title'] ) ? (string) $report['prompt_title'] : Catalog::title( $this->config, $prompt );
		$overall    = isset( $report['overall'] ) ? (string) $report['overall'] : 'good';
		$summary    = isset( $report['summary'] ) ? (string) $report['summary'] : '';
		$ai         = isset( $report['ai'] ) && is_array( $report['ai'] ) ? $report['ai'] : array();
		$created    = isset( $report['created'] ) ? (int) $report['created'] : 0;
		$ai_ok      = isset( $ai['status'] ) && 'ok' === $ai['status'];
		$ai_message = isset( $ai['message'] ) ? (string) $ai['message'] : '';

		echo '<section class="cokama-sai-report" id="cokama-sai-report">';
		$this->render_report_disclaimer();

		echo '<header class="cokama-sai-report__head">';
		echo '<h2>' . esc_html( $title ) . '</h2>';
		if ( $created > 0 ) {
			echo '<p class="cokama-sai-report__date">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $created ) ) . '</p>';
		}
		echo '<p class="cokama-sai-report__overall cokama-sai-overall cokama-sai-overall--' . esc_attr( str_replace( ' ', '-', $overall ) ) . '">' . esc_html( $this->overall_label( $overall ) ) . '</p>';
		echo '</header>';

		if ( ! $ai_ok && '' !== $ai_message ) {
			echo '<div class="cokama-sai-notice cokama-sai-notice--info">';
			echo '<p>' . esc_html( $ai_message ) . ' <a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Open Settings > Connectors', 'cokama-site-assistant' ) . '</a></p>';
			echo '</div>';
		}

		echo '<div class="cokama-sai-report__summary"><h3>' . esc_html__( 'Summary', 'cokama-site-assistant' ) . '</h3><p>' . esc_html( $summary ) . '</p></div>';

		$groups   = array(
			'critical' => __( 'Urgent', 'cokama-site-assistant' ),
			'high'     => __( 'High', 'cokama-site-assistant' ),
			'medium'   => __( 'Medium', 'cokama-site-assistant' ),
			'low'      => __( 'Low', 'cokama-site-assistant' ),
			'info'     => __( 'Information', 'cokama-site-assistant' ),
		);
		$findings = isset( $report['findings'] ) && is_array( $report['findings'] ) ? $report['findings'] : array();
		foreach ( $groups as $severity => $label ) {
			$items = array_values(
				array_filter(
					$findings,
					static function ( $finding ) use ( $severity ) {
						return is_array( $finding ) && isset( $finding['severity'] ) && (string) $finding['severity'] === $severity;
					}
				)
			);
			if ( empty( $items ) ) {
				continue;
			}
			echo '<div class="cokama-sai-group cokama-sai-group--' . esc_attr( $severity ) . '">';
			echo '<h3>' . esc_html( $label ) . ' <span class="cokama-sai-count">' . esc_html( (string) count( $items ) ) . '</span></h3>';
			foreach ( $items as $finding ) {
				$this->render_finding( $finding );
			}
			echo '</div>';
		}

		if ( ! $is_print ) {
			echo '<div class="iwt-report-actions cokama-sai-report__actions">';
			echo '<a class="button" href="' . esc_url( $this->print_url( $id ) ) . '">' . esc_html__( 'Print', 'cokama-site-assistant' ) . '</a>';
			echo '</div>';
			echo '<div class="cokama-sai-inline-disclaimer">' . esc_html( Disclaimer::short_text( $this->config ) ) . '</div>';
			echo '<button type="button" class="button button-primary cokama-sai-run" data-cokama-sai-run="' . esc_attr( $prompt ) . '"' . disabled( ! Disclaimer::is_accepted( get_current_user_id(), $this->config ) || Settings::is_disabled( $this->config ), true, false ) . '>' . esc_html__( 'Run again', 'cokama-site-assistant' ) . '</button>';
			echo '<div class="cokama-sai-progress" data-progress-for="' . esc_attr( $prompt ) . '" hidden>';
			echo '<div class="iwt-progress__row"><span class="cokama-sai-progress__label" role="status" aria-live="polite"></span></div>';
			echo '<div class="iwt-progress__track"><div class="iwt-progress__bar" style="width:0%"></div></div>';
			echo '<p class="cokama-sai-progress__error" role="alert" hidden></p>';
			echo '</div>';
		}

		$this->render_report_disclaimer();
		echo '</section>';
	}

	/**
	 * Disclaimer text block placed at the top and foot of every report.
	 *
	 * @return void
	 */
	private function render_report_disclaimer() {
		echo '<div class="cokama-sai-report__disclaimer" role="note"><p><strong>' . esc_html( Disclaimer::short_text( $this->config ) ) . '</strong></p><p>' . esc_html( Disclaimer::full_text( $this->config ) ) . '</p></div>';
	}

	/**
	 * One finding card.
	 *
	 * @param array<string,mixed> $finding Finding.
	 * @return void
	 */
	private function render_finding( array $finding ) {
		$severity = isset( $finding['severity'] ) ? (string) $finding['severity'] : 'info';
		$title    = isset( $finding['title'] ) ? (string) $finding['title'] : '';
		$plain    = isset( $finding['plain_explanation'] ) ? (string) $finding['plain_explanation'] : ( isset( $finding['detail'] ) ? (string) $finding['detail'] : '' );
		$action   = isset( $finding['what_to_do'] ) ? (string) $finding['what_to_do'] : ( isset( $finding['fix_steps'] ) ? (string) $finding['fix_steps'] : '' );
		$detail   = isset( $finding['detail'] ) ? (string) $finding['detail'] : '';
		$evidence = isset( $finding['evidence'] ) ? (string) $finding['evidence'] : '';

		echo '<article class="iwt-result iwt-result--' . esc_attr( 'critical' === $severity ? 'critical' : ( in_array( $severity, array( 'high', 'medium' ), true ) ? 'recommended' : ( 'low' === $severity ? 'recommended' : 'info' ) ) ) . '">';
		echo '<h4 class="iwt-result__title">' . esc_html( $title ) . '</h4>';
		echo '<p>' . esc_html( $plain ) . '</p>';
		echo '<div class="iwt-result__section"><h5>' . esc_html__( 'What to do', 'cokama-site-assistant' ) . '</h5><p>' . esc_html( $action ) . '</p></div>';
		echo '<details class="cokama-sai-technical"><summary>' . esc_html__( 'Technical details', 'cokama-site-assistant' ) . '</summary>';
		echo '<p>' . esc_html( $detail ) . '</p>';
		if ( '' !== $evidence ) {
			echo '<p class="cokama-sai-evidence"><code>' . esc_html( $evidence ) . '</code></p>';
		}
		echo '</details>';
		echo '</article>';
	}

	/**
	 * Human overall status.
	 *
	 * @param string $overall Status key.
	 * @return string
	 */
	private function overall_label( $overall ) {
		switch ( (string) $overall ) {
			case 'urgent':
				return __( 'Overall: urgent', 'cokama-site-assistant' );
			case 'needs attention':
				return __( 'Overall: needs attention', 'cokama-site-assistant' );
		}
		return __( 'Overall: good', 'cokama-site-assistant' );
	}

	/**
	 * Print view URL for a report.
	 *
	 * @param int $id Report id.
	 * @return string
	 */
	private function print_url( $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'page'             => COKAMA_SAI_SLUG,
					'cokama_sai_print' => (int) $id,
				),
				admin_url( 'admin.php' )
			),
			'cokama_sai_print_' . (int) $id
		);
	}

	/**
	 * Clean print view.
	 *
	 * @param int $id Report id.
	 * @return void
	 */
	private function render_print( $id ) {
		check_admin_referer( 'cokama_sai_print_' . (int) $id );
		$report = ( new Reports( $this->config ) )->get( (int) $id );
		if ( ! is_array( $report ) ) {
			wp_die( esc_html__( 'That report could not be found.', 'cokama-site-assistant' ) );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8" />';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1" />';
		echo '<meta name="robots" content="noindex, nofollow" />';
		echo '<title>' . esc_html( sprintf( /* translators: %s: report title */ __( '%s report', 'cokama-site-assistant' ), isset( $report['prompt_title'] ) ? (string) $report['prompt_title'] : '' ) ) . '</title>';
		wp_enqueue_style( 'cokama-sai-print', COKAMA_SAI_URL . 'assets/css/print.css', array(), COKAMA_SAI_VERSION );
		wp_print_styles( array( 'cokama-sai-print' ) );
		echo '</head><body>';
		echo '<main class="cokama-sai-print">';
		echo '<p class="cokama-sai-print__actions"><button type="button" class="cokama-sai-print-btn" data-print="1">' . esc_html__( 'Print', 'cokama-site-assistant' ) . '</button></p>';
		echo '<p class="cokama-sai-print__site">' . esc_html( get_bloginfo( 'name' ) ) . '</p>';
		$this->render_report( $report, true );
		echo '</main>';
		wp_enqueue_script( 'cokama-sai-print', COKAMA_SAI_URL . 'assets/js/print.js', array(), COKAMA_SAI_VERSION, true );
		wp_print_scripts( array( 'cokama-sai-print' ) );
		echo '</body></html>';
		exit;
	}

	/**
	 * Reports tab.
	 *
	 * @return void
	 */
	private function render_reports_tab() {
		$filter = sanitize_key( (string) filter_input( INPUT_GET, 'prompt', FILTER_SANITIZE_SPECIAL_CHARS ) );
		if ( ! Catalog::exists( $filter ) ) {
			$filter = '';
		}
		$reports = ( new Reports( $this->config ) )->list_reports( $filter, 30 );
		echo '<nav class="cokama-sai-filter" aria-label="' . esc_attr__( 'Filter reports by check', 'cokama-site-assistant' ) . '">';
		$choices = array( '' => __( 'All', 'cokama-site-assistant' ) );
		foreach ( Catalog::ids() as $id ) {
			$choices[ $id ] = Catalog::title( $this->config, $id );
		}
		foreach ( $choices as $key => $label ) {
			$url   = wp_nonce_url(
				add_query_arg(
					array(
						'page'   => COKAMA_SAI_SLUG,
						'tab'    => 'reports',
						'prompt' => $key,
					),
					admin_url( 'admin.php' )
				),
				'cokama_sai_tab'
			);
			$class = $filter === $key ? 'button button-primary' : 'button';
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</nav>';

		if ( empty( $reports ) ) {
			echo '<p>' . esc_html__( 'No reports yet. Run a check on the Security tab.', 'cokama-site-assistant' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped cokama-sai-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Date', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Check', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Overall', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Findings', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'AI', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Actions', 'cokama-site-assistant' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $reports as $report ) {
			$id      = isset( $report['id'] ) ? (int) $report['id'] : 0;
			$created = isset( $report['created'] ) ? (int) $report['created'] : 0;
			$counts  = isset( $report['counts'] ) && is_array( $report['counts'] ) ? $report['counts'] : array();
			$total   = 0;
			foreach ( $counts as $count ) {
				$total += (int) $count;
			}
			$view   = wp_nonce_url(
				add_query_arg(
					array(
						'page'   => COKAMA_SAI_SLUG,
						'tab'    => 'security',
						'report' => $id,
					),
					admin_url( 'admin.php' )
				),
				'cokama_sai_tab'
			);
			$status = isset( $report['ai']['status'] ) ? (string) $report['ai']['status'] : '';
			echo '<tr>';
			echo '<td>' . esc_html( $created > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $created ) : '' ) . '</td>';
			echo '<td>' . esc_html( isset( $report['prompt_title'] ) ? (string) $report['prompt_title'] : '' ) . '</td>';
			echo '<td>' . esc_html( $this->overall_label( isset( $report['overall'] ) ? (string) $report['overall'] : '' ) ) . '</td>';
			echo '<td>' . esc_html( (string) $total ) . '</td>';
			echo '<td>' . esc_html( 'ok' === $status ? __( 'AI explanation included', 'cokama-site-assistant' ) : __( 'Built-in text only', 'cokama-site-assistant' ) ) . '</td>';
			echo '<td><a class="button" href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'cokama-site-assistant' ) . '</a> <a class="button" href="' . esc_url( $this->print_url( $id ) ) . '">' . esc_html__( 'Print', 'cokama-site-assistant' ) . '</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Log tab.
	 *
	 * @return void
	 */
	private function render_log_tab() {
		$log   = new Log( $this->config );
		$page  = max( 1, absint( (string) filter_input( INPUT_GET, 'paged', FILTER_SANITIZE_NUMBER_INT ) ) );
		$rows  = $log->page( 20, $page );
		$count = $log->count();
		echo '<p>' . esc_html__( 'Runs are kept for 90 days. Log rows cannot be edited or deleted individually.', 'cokama-site-assistant' ) . '</p>';
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No runs logged yet.', 'cokama-site-assistant' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped cokama-sai-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Time (UTC)', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Check', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Findings', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Tokens', 'cokama-site-assistant' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Provider / model', 'cokama-site-assistant' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$tokens      = (int) $row['tokens_in'] + (int) $row['tokens_out'];
			$tokens_text = $tokens . ( ! empty( $row['tokens_estimated'] ) ? ' (' . __( 'estimated', 'cokama-site-assistant' ) . ')' : '' );
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row['time'] ) . '</td>';
			echo '<td>' . esc_html( (string) $row['prompt'] ) . '</td>';
			echo '<td>' . esc_html( (string) $row['status'] ) . '</td>';
			echo '<td>' . esc_html( sprintf( 'critical %1$d, high %2$d, medium %3$d, low %4$d, info %5$d', (int) $row['count_critical'], (int) $row['count_high'], (int) $row['count_medium'], (int) $row['count_low'], (int) $row['count_info'] ) ) . '</td>';
			echo '<td>' . esc_html( $tokens_text ) . '</td>';
			echo '<td>' . esc_html( trim( (string) $row['provider'] . ' ' . (string) $row['model'] ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		$pages = max( 1, (int) ceil( $count / 20 ) );
		echo '<div class="tablenav"><div class="tablenav-pages">';
		if ( $page > 1 ) {
			$prev = wp_nonce_url(
				add_query_arg(
					array(
						'page'  => COKAMA_SAI_SLUG,
						'tab'   => 'log',
						'paged' => $page - 1,
					),
					admin_url( 'admin.php' )
				),
				'cokama_sai_tab'
			);
			echo '<a class="button" href="' . esc_url( $prev ) . '">' . esc_html__( 'Previous', 'cokama-site-assistant' ) . '</a> ';
		}
		echo '<span class="displaying-num">' . esc_html( sprintf( /* translators: 1: page, 2: total pages */ __( 'Page %1$d of %2$d', 'cokama-site-assistant' ), $page, $pages ) ) . '</span>';
		if ( $page < $pages ) {
			$next = wp_nonce_url(
				add_query_arg(
					array(
						'page'  => COKAMA_SAI_SLUG,
						'tab'   => 'log',
						'paged' => $page + 1,
					),
					admin_url( 'admin.php' )
				),
				'cokama_sai_tab'
			);
			echo ' <a class="button" href="' . esc_url( $next ) . '">' . esc_html__( 'Next', 'cokama-site-assistant' ) . '</a>';
		}
		echo '</div></div>';
	}

	/**
	 * Settings tab.
	 *
	 * @return void
	 */
	private function render_settings_tab() {
		$settings = Settings::get( $this->config );
		$names    = ProviderStatus::connected_names();
		$meter    = new UsageMeter( $this->config );
		$totals   = $meter->monthly_totals();
		$used     = (int) $totals['in'] + (int) $totals['out'];
		$cap      = max( 0, (int) $settings['monthly_cap_tokens'] );
		$percent  = $cap > 0 ? min( 100, (int) round( $used / $cap * 100 ) ) : 100;
		$cost     = $meter->estimate_cost( (int) $totals['in'], (int) $totals['out'] );

		echo '<section class="cokama-sai-settings">';
		echo '<h2>' . esc_html__( 'AI provider', 'cokama-site-assistant' ) . '</h2>';
		if ( empty( $names ) ) {
			echo '<p>' . esc_html__( 'No AI provider connected.', 'cokama-site-assistant' ) . ' <a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Connect a provider in Settings > Connectors', 'cokama-site-assistant' ) . '</a>. ' . esc_html__( 'The checks still run without AI, using the built-in explanations.', 'cokama-site-assistant' ) . '</p>';
		} else {
			echo '<p><strong>' . esc_html( sprintf( /* translators: %s: provider names */ __( 'Connected: %s', 'cokama-site-assistant' ), implode( ', ', $names ) ) . ' ✓' ) . '</strong> <a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Manage connectors', 'cokama-site-assistant' ) . '</a></p>';
		}

		echo '<h2>' . esc_html__( 'Usage this month', 'cokama-site-assistant' ) . '</h2>';
		echo '<div class="cokama-sai-usage">';
		echo '<div class="iwt-progress__row"><span>' . esc_html( sprintf( /* translators: 1: used tokens, 2: cap tokens */ __( '%1$s of %2$s tokens used', 'cokama-site-assistant' ), number_format_i18n( $used ), number_format_i18n( $cap ) ) ) . '</span><span>' . esc_html( $percent . '%' ) . '</span></div>';
		echo '<div class="iwt-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) $percent ) . '"><div class="iwt-progress__bar" style="width:' . esc_attr( (string) $percent ) . '%"></div></div>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: 1: calls, 2: input tokens, 3: output tokens */ __( '%1$d AI calls: %2$s input tokens, %3$s output tokens.', 'cokama-site-assistant' ), (int) $totals['calls'], number_format_i18n( (int) $totals['in'] ), number_format_i18n( (int) $totals['out'] ) ) ) . '</p>';
		if ( null !== $cost ) {
			echo '<p class="description">' . esc_html( sprintf( /* translators: %s: estimated cost */ __( 'Estimated cost this month: %s (in the currency of the prices you entered).', 'cokama-site-assistant' ), number_format_i18n( $cost, 2 ) ) ) . '</p>';
		}
		echo '</div>';
		if ( $meter->cap_reached() ) {
			echo '<p class="cokama-sai-notice cokama-sai-notice--warning">' . esc_html__( 'The monthly cap has been reached. AI explanations are paused until the 1st of next month or until you raise the cap.', 'cokama-site-assistant' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Settings', 'cokama-site-assistant' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cokama-sai-settings__form">';
		echo '<input type="hidden" name="action" value="cokama_sai_settings" />';
		wp_nonce_field( 'cokama_sai_settings' );
		echo '<p><label for="cokama-sai-cap">' . esc_html__( 'Monthly token cap', 'cokama-site-assistant' ) . '</label><br />';
		echo '<input type="number" min="0" step="1" id="cokama-sai-cap" name="monthly_cap_tokens" value="' . esc_attr( (string) $settings['monthly_cap_tokens'] ) . '" class="small-text" /> ';
		echo '<span class="description">' . esc_html__( 'When reached, AI explanations stop until next month. The checks still run.', 'cokama-site-assistant' ) . '</span></p>';
		echo '<p><label for="cokama-sai-price-in">' . esc_html__( 'Price per 1M input tokens (optional)', 'cokama-site-assistant' ) . '</label><br />';
		echo '<input type="text" id="cokama-sai-price-in" name="price_input_per_million" value="' . esc_attr( (string) $settings['price_input_per_million'] ) . '" class="small-text" inputmode="decimal" /></p>';
		echo '<p><label for="cokama-sai-price-out">' . esc_html__( 'Price per 1M output tokens (optional)', 'cokama-site-assistant' ) . '</label><br />';
		echo '<input type="text" id="cokama-sai-price-out" name="price_output_per_million" value="' . esc_attr( (string) $settings['price_output_per_million'] ) . '" class="small-text" inputmode="decimal" /></p>';
		echo '<p><label><input type="checkbox" name="remove_on_uninstall" value="1"' . checked( ! empty( $settings['remove_on_uninstall'] ), true, false ) . ' /> ' . esc_html__( 'Remove all data on uninstall (options, log, reports and disclaimer acceptances)', 'cokama-site-assistant' ) . '</label></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save settings', 'cokama-site-assistant' ) . '</button></p>';
		echo '</form>';

		echo '<h2>' . esc_html__( 'Pause assistant', 'cokama-site-assistant' ) . '</h2>';
		echo '<p>' . esc_html__( 'Pausing stops every check and AI call until you resume. You can also add define( \'COKAMA_SA_DISABLED\', true ); to wp-config.php.', 'cokama-site-assistant' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cokama_sai_pause" />';
		wp_nonce_field( 'cokama_sai_pause' );
		$paused = Settings::is_paused( $this->config );
		echo '<input type="hidden" name="paused" value="' . esc_attr( $paused ? '0' : '1' ) . '" />';
		echo '<button type="submit" class="button">' . esc_html( $paused ? __( 'Resume assistant', 'cokama-site-assistant' ) : __( 'Pause assistant', 'cokama-site-assistant' ) ) . '</button>';
		echo '</form>';

		echo '<h2>' . esc_html__( 'Full disclaimer', 'cokama-site-assistant' ) . '</h2>';
		echo '<p>' . esc_html( Disclaimer::full_text( $this->config ) ) . '</p>';
		echo '</section>';
	}

	/**
	 * Accept the disclaimer (capability + nonce).
	 *
	 * @return void
	 */
	public function handle_disclaimer() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'cokama-site-assistant' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cokama_sai_disclaimer' );
		$user_id = get_current_user_id();
		Disclaimer::accept( $user_id, $this->config );
		( new Log( $this->config ) )->insert(
			array(
				'time'               => gmdate( 'Y-m-d H:i:s' ),
				'user_id'            => $user_id,
				'prompt'             => 'disclaimer',
				'status'             => 'accepted',
				'disclaimer_version' => $this->config->disclaimer_version(),
			)
		);
		$this->redirect_to_tab( 'security' );
	}

	/**
	 * Save settings (capability + nonce).
	 *
	 * @return void
	 */
	public function handle_settings() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'cokama-site-assistant' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cokama_sai_settings' );
		$input = array(
			'monthly_cap_tokens'       => isset( $_POST['monthly_cap_tokens'] ) ? absint( wp_unslash( $_POST['monthly_cap_tokens'] ) ) : Settings::DEFAULT_CAP,
			'price_input_per_million'  => isset( $_POST['price_input_per_million'] ) ? sanitize_text_field( wp_unslash( $_POST['price_input_per_million'] ) ) : '',
			'price_output_per_million' => isset( $_POST['price_output_per_million'] ) ? sanitize_text_field( wp_unslash( $_POST['price_output_per_million'] ) ) : '',
			'remove_on_uninstall'      => ! empty( $_POST['remove_on_uninstall'] ),
		);
		Settings::save( $this->config, $input );
		$this->redirect_to_tab( 'settings' );
	}

	/**
	 * Pause or resume (capability + nonce).
	 *
	 * @return void
	 */
	public function handle_pause() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'cokama-site-assistant' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cokama_sai_pause' );
		$paused = isset( $_POST['paused'] ) ? (bool) absint( wp_unslash( $_POST['paused'] ) ) : false;
		Settings::set_paused( $this->config, $paused );
		$this->redirect_to_tab( 'settings' );
	}

	/**
	 * Start a run (AJAX; capability + nonce).
	 *
	 * @return void
	 */
	public function ajax_run_start() {
		$this->check_ajax();
		check_ajax_referer( 'cokama_sai_run', 'nonce' );
		$prompt = isset( $_POST['prompt'] ) ? sanitize_key( wp_unslash( $_POST['prompt'] ) ) : '';
		$result = ( new Runner( $this->config ) )->start( $prompt, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				),
				403
			);
		}
		wp_send_json_success( $result );
	}

	/**
	 * Step a run (AJAX; capability + nonce).
	 *
	 * @return void
	 */
	public function ajax_run_step() {
		$this->check_ajax();
		check_ajax_referer( 'cokama_sai_run', 'nonce' );
		$token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$result = ( new Runner( $this->config ) )->step( $token, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				),
				403
			);
		}
		if ( ! empty( $result['done'] ) && isset( $result['report']['id'] ) ) {
			$result['viewUrl'] = add_query_arg(
				array(
					'page'     => COKAMA_SAI_SLUG,
					'tab'      => 'security',
					'report'   => (int) $result['report']['id'],
					'_wpnonce' => wp_create_nonce( 'cokama_sai_tab' ),
				),
				admin_url( 'admin.php' )
			);
		}
		wp_send_json_success( $result );
	}

	/**
	 * Dismiss the Pro line for this user forever (AJAX; capability + nonce).
	 *
	 * @return void
	 */
	public function ajax_dismiss_pro() {
		$this->check_ajax();
		check_ajax_referer( 'cokama_sai_pro', 'nonce' );
		update_user_meta( get_current_user_id(), 'cokama_sai_pro_dismissed', '1' );
		wp_send_json_success( array( 'dismissed' => true ) );
	}

	/**
	 * Shared AJAX guard.
	 *
	 * @return void
	 */
	private function check_ajax() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'cokama-site-assistant' ) ), 403 );
		}
	}

	/**
	 * Redirect back to a tab after a form post.
	 *
	 * @param string $tab Tab key.
	 * @return void
	 */
	private function redirect_to_tab( $tab ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'page' => COKAMA_SAI_SLUG,
					'tab'  => $tab,
				),
				admin_url( 'admin.php' )
			),
			'cokama_sai_tab'
		);
		wp_safe_redirect( $url );
		exit;
	}
}
