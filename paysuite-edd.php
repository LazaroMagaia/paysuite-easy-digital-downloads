<?php
/**
 * Plugin Name:       PaySuite for Easy Digital Downloads
 * Plugin URI:        https://github.com/LazaroMagaia/paysuite-easy-digital-downloads
 * Description:       Aceite pagamentos via PaySuite (M-Pesa, e-Mola, Mkesh, cartão) no Easy Digital Downloads.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  easy-digital-downloads
 * Author:            PaySuite
 * Author URI:        https://paysuite.co.mz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       paysuite-edd
 */

defined( 'ABSPATH' ) || exit;

define( 'PAYSUITE_EDD_DIR', plugin_dir_path( __FILE__ ) );

// Ligações mostradas na lista de plugins. Mude aqui quando o repositório mudar de organização.
define( 'PAYSUITE_EDD_DOCS_URL', 'https://github.com/LazaroMagaia/paysuite-easy-digital-downloads#readme' );
define( 'PAYSUITE_EDD_SITE_URL', 'https://paysuite.co.mz' );

require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-currency.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-settings.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-client.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-webhook.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-gateway.php';

PaySuite_EDD_Currency::init();
PaySuite_EDD_Settings::init();
PaySuite_EDD_Webhook::init();
PaySuite_EDD_Gateway::init();

/**
 * Acrescenta as ligações de documentação e do site da PaySuite na lista de plugins.
 *
 * @param string[] $links Ligações já existentes.
 * @param string   $file  Ficheiro principal do plugin da linha atual.
 * @return string[]
 */
function paysuite_edd_row_meta( $links, $file ) {
    if ( plugin_basename( __FILE__ ) !== $file ) {
        return $links;
    }

    $links[] = '<a href="' . esc_url( PAYSUITE_EDD_DOCS_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentação', 'paysuite-edd' ) . '</a>';
    $links[] = '<a href="' . esc_url( PAYSUITE_EDD_SITE_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'PaySuite', 'paysuite-edd' ) . '</a>';

    return $links;
}
add_filter( 'plugin_row_meta', 'paysuite_edd_row_meta', 10, 2 );