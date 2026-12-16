<?php
defined( 'ABSPATH' ) || exit;

class PaySuite_EDD_Settings {

	const SECTION = 'paysuite';

	public static function init(): void {
		add_filter( 'edd_settings_sections_gateways', array( __CLASS__, 'add_section' ) );
		add_filter( 'edd_settings_gateways', array( __CLASS__, 'add_fields' ) );
	}

	public static function add_section( array $sections ): array {
		$sections[ self::SECTION ] = 'PaySuite';

		return $sections;
	}

	public static function add_fields( array $settings ): array {
		$settings[ self::SECTION ] = array(
			'paysuite_settings_header' => array(
				'id'   => 'paysuite_settings_header',
				'name' => '<strong>' . esc_html__( 'Definições do PaySuite', 'paysuite-edd' ) . '</strong>',
				'type' => 'header',
			),
			'paysuite_token'           => array(
				'id'   => 'paysuite_token',
				'name' => esc_html__( 'Token da API', 'paysuite-edd' ),
				'desc' => esc_html__( 'Token de acesso obtido no painel do PaySuite.', 'paysuite-edd' ),
				'type' => 'password',
			),
			'paysuite_webhook_secret'  => array(
				'id'   => 'paysuite_webhook_secret',
				'name' => esc_html__( 'Segredo do webhook', 'paysuite-edd' ),
				'desc' => esc_html__( 'Usado para validar a assinatura X-Signature dos webhooks.', 'paysuite-edd' ),
				'type' => 'password',
			),
		);

		return $settings;
	}

	public static function token(): string {
		return trim( (string) edd_get_option( 'paysuite_token', '' ) );
	}

	public static function webhook_secret(): string {
		return trim( (string) edd_get_option( 'paysuite_webhook_secret', '' ) );
	}
}
