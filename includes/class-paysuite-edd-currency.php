<?php
defined( 'ABSPATH' ) || exit;

/**
 * Acrescenta o Metical moçambicano (MZN) às moedas do Easy Digital Downloads.
 */
class PaySuite_EDD_Currency {

	public static function init(): void {
		add_filter( 'edd_currencies', array( __CLASS__, 'add_currency' ) );

		// Símbolo antes ou depois do valor, conforme a definição da loja.
		add_filter( 'edd_mzn_currency_filter_before', array( __CLASS__, 'format_before' ), 10, 3 );
		add_filter( 'edd_mzn_currency_filter_after', array( __CLASS__, 'format_after' ), 10, 3 );
	}

	public static function add_currency( array $currencies ): array {
		if ( ! isset( $currencies['MZN'] ) ) {
			$currencies['MZN'] = __( 'Metical moçambicano (MZN)', 'paysuite-edd' );
		}

		return $currencies;
	}

	public static function format_before( $formatted, $currency, $price ) {
		return 'MT ' . $price;
	}

	public static function format_after( $formatted, $currency, $price ) {
		return $price . ' MT';
	}
}
