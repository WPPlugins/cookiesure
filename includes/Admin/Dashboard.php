<?php
/**
 * WordPress dashboard widget: visitors this week + privacy health.
 *
 * @package CookieSure
 */

namespace CookieSure\Admin;

use CookieSure\Settings;
use CookieSure\Stats\Report;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One small card on the WordPress dashboard.
 */
final class Dashboard {

	/**
	 * Registers hooks.
	 */
	public static function register() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
	}

	/**
	 * Widget CSS, on the Dashboard screen only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function styles( $hook ) {
		if ( 'index.php' === $hook && current_user_can( Menu::CAP ) ) {
			wp_enqueue_style( 'cookiesure-dashboard', COOKIESURE_URL . 'assets/dashboard/widget.css', array(), \CookieSure\Plugin::ver( 'assets/dashboard/widget.css' ) );
		}
	}

	/**
	 * Adds the widget for people who can manage the plugin.
	 */
	public static function add() {
		if ( current_user_can( Menu::CAP ) ) {
			wp_add_dashboard_widget( 'cookiesure_dashboard', esc_html( \CookieSure\Plugin::brand()['name'] ), array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Widget body.
	 */
	public static function render() {
		$health = Rest::health_report();
		$todo   = count( $health['todo'] );
		$stats  = admin_url( 'admin.php?page=cookiesure-stats' );
		$fix    = admin_url( 'admin.php?page=cookiesure' );
		?>
		<div class="cs-dw">
			<?php
			if ( Settings::get( 'stats_on' ) ) :
				$week = Report::summary( 7 );
				$max  = max( 1, max( wp_list_pluck( $week['series'], 'visitors' ) ) );
				?>
				<div class="cs-dw-nums">
					<div><?php esc_html_e( 'Visitors this week', 'cookiesure' ); ?><strong><?php echo esc_html( number_format_i18n( $week['visitors'] ) ); ?></strong></div>
					<div><?php esc_html_e( 'Page views', 'cookiesure' ); ?><strong><?php echo esc_html( number_format_i18n( $week['views'] ) ); ?></strong></div>
				</div>
				<div class="cs-dw-bars" role="img" aria-label="<?php esc_attr_e( 'Visitors per day, last 7 days', 'cookiesure' ); ?>">
					<?php foreach ( $week['series'] as $d ) : ?>
						<span style="height: <?php echo (int) round( 100 * $d['visitors'] / $max ); ?>%" title="<?php echo esc_attr( $d['day'] . ': ' . $d['visitors'] ); ?>"></span>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<p class="cs-dw-health <?php echo $todo ? 'cs-dw-warn' : 'cs-dw-ok'; ?>">
				<?php
				if ( ! $health['time'] ) {
					esc_html_e( 'Privacy health: no scan yet.', 'cookiesure' );
				} elseif ( $todo ) {
					/* translators: %d: number of privacy problems. */
					echo esc_html( sprintf( _n( 'Privacy health: %d thing to fix.', 'Privacy health: %d things to fix.', $todo, 'cookiesure' ), $todo ) );
				} else {
					esc_html_e( 'Privacy health: all good.', 'cookiesure' );
				}
				?>
			</p>
			<p style="margin: 0;">
				<a href="<?php echo esc_url( $stats ); ?>"><?php esc_html_e( 'Open stats', 'cookiesure' ); ?></a>
				&nbsp;·&nbsp;
				<a href="<?php echo esc_url( $fix ); ?>"><?php echo $todo || ! $health['time'] ? esc_html__( 'Check privacy health', 'cookiesure' ) : esc_html__( 'Privacy health', 'cookiesure' ); ?></a>
			</p>
		</div>
		<?php
	}
}
