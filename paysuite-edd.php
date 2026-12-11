<?php
/**
 * Plugin Name:       PaySuite for Easy Digital Downloads
 * Plugin URI:        https://paysuite.tech
 * Description:       Aceite pagamentos via PaySuite (M-Pesa, e-Mola, Mkesh, cartão) no Easy Digital Downloads.
 * Version:           0.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  easy-digital-downloads
 * Author:            PaySuite
 * Author URI:        https://paysuite.tech
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       paysuite-edd
 */

defined( 'ABSPATH' ) || exit;

define( 'PAYSUITE_EDD_DIR', plugin_dir_path( __FILE__ ) );

require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-currency.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-settings.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-client.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-webhook.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-gateway.php';

PaySuite_EDD_Currency::init();
PaySuite_EDD_Settings::init();
PaySuite_EDD_Webhook::init();
PaySuite_EDD_Gateway::init();