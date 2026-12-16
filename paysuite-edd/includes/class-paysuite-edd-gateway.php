<?php
defined( 'ABSPATH' ) || exit;

class PaySuite_EDD_Gateway {

	const ID = 'paysuite';

	public static function init(): void {
		add_filter( 'edd_payment_gateways', array( __CLASS__, 'register' ) );

		// Troca o formulário de cartão do EDD por uma mensagem (é um redirecionamento).
		add_action( 'edd_' . self::ID . '_cc_form', array( __CLASS__, 'checkout_notice' ) );

		// Processa o pagamento quando o cliente escolhe o PaySuite.
		add_action( 'edd_gateway_' . self::ID, array( __CLASS__, 'process_payment' ) );

		// O PaySuite só aceita MZN: esconde-o no checkout se a loja usar outra moeda.
		add_filter( 'edd_enabled_payment_gateways', array( __CLASS__, 'only_mzn' ) );
	}

	public static function register( array $gateways ): array {
		$gateways[ self::ID ] = array(
			'admin_label'    => 'PaySuite',
			'checkout_label' => __( 'PaySuite (M-Pesa, e-Mola, Mkesh, cartão)', 'paysuite-edd' ),
		);

		return $gateways;
	}

	public static function checkout_notice(): void {
		echo '<p>' . esc_html__( 'Vai ser redirecionado para o PaySuite para concluir o pagamento.', 'paysuite-edd' ) . '</p>';
	}

	public static function only_mzn( array $gateways ): array {
		if ( 'MZN' !== edd_get_currency() ) {
			unset( $gateways[ self::ID ] );
		}

		return $gateways;
	}

	/**
	 * Chamado pelo EDD quando o cliente submete o checkout com o PaySuite.
	 */
	public static function process_payment( array $purchase_data ): void {
		if ( ! wp_verify_nonce( $purchase_data['gateway_nonce'] ?? '', 'edd-gateway' ) ) {
			wp_die( esc_html__( 'A verificação de segurança falhou.', 'paysuite-edd' ), esc_html__( 'Erro', 'paysuite-edd' ), array( 'response' => 403 ) );
		}

		$back = '?payment-mode=' . $purchase_data['post_data']['edd-gateway'];

		// Validação no servidor: esconder o gateway no checkout não chega.
		if ( 'MZN' !== edd_get_currency() ) {
			edd_set_error( 'paysuite_currency', __( 'O PaySuite só aceita pagamentos em MZN.', 'paysuite-edd' ) );
			edd_send_back_to_checkout( $back );
			return;
		}

		try {
			self::start_payment( $purchase_data, $back );
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Registo de falhas de pagamento.
			error_log( 'PaySuite erro: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine() );

			edd_set_error( 'paysuite_error', __( 'Não foi possível iniciar o pagamento no PaySuite. Tente novamente.', 'paysuite-edd' ) );
			edd_send_back_to_checkout( $back );
		}
	}

	private static function start_payment( array $purchase_data, string $back ): void {
		// 1. Registar a compra como pendente.
		$payment_id = edd_insert_payment(
			array(
				'price'        => $purchase_data['price'],
				'date'         => $purchase_data['date'],
				'user_email'   => $purchase_data['user_email'],
				'purchase_key' => $purchase_data['purchase_key'],
				'currency'     => edd_get_currency(),
				'downloads'    => $purchase_data['downloads'],
				'user_info'    => $purchase_data['user_info'],
				'cart_details' => $purchase_data['cart_details'],
				'gateway'      => self::ID,
				'status'       => 'pending',
			)
		);

		if ( ! $payment_id ) {
			edd_record_gateway_error(
				__( 'Erro de pagamento', 'paysuite-edd' ),
				__( 'Não foi possível criar a compra antes de enviar o cliente para o PaySuite.', 'paysuite-edd' )
			);
			edd_set_error( 'paysuite_error', __( 'Não foi possível criar a compra. Tente novamente.', 'paysuite-edd' ) );
			edd_send_back_to_checkout( $back );
		}

		// Referência única na conta PaySuite (só alfanumérica): id da compra + sufixo aleatório.
		// O id sozinho repete-se entre sites e testes, e o PaySuite recusa referências repetidas.
		$reference = 'EDD' . $payment_id . 'X' . wp_generate_password( 8, false, false );

		edd_update_payment_meta( $payment_id, '_paysuite_reference', $reference );

		$client = new PaySuite_EDD_Client( PaySuite_EDD_Settings::token() );

		// 2. Contacto do cliente: usa o existente (por email) ou cria um novo.
		$first = trim( (string) ( $purchase_data['user_info']['first_name'] ?? '' ) );
		$last  = trim( (string) ( $purchase_data['user_info']['last_name'] ?? '' ) );
		$name  = trim( $first . ' ' . $last );

		$contact_id = $client->get_or_create_contact(
			'' !== $name ? $name : 'Cliente',
			(string) $purchase_data['user_email']
		);

		// 3. Pedido de pagamento. O return_url é curto e sem query string:
		//    o PaySuite devolve erro 500 com URLs longos.
		$request = array(
			'amount'       => number_format( (float) $purchase_data['price'], 2, '.', '' ),
			'reference'    => $reference,
			'description'  => sprintf( 'Compra #%d', $payment_id ),
			'return_url'   => PaySuite_EDD_Webhook::return_url( (int) $payment_id ),
			'callback_url' => PaySuite_EDD_Webhook::callback_url(),
		);

		if ( is_wp_error( $contact_id ) ) {
			// Sem contacto o checkout continua a funcionar: pede os dados ao cliente.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Registo de falhas de pagamento.
			error_log( 'PaySuite contacto: ' . $contact_id->get_error_message() );
		} elseif ( '' !== $contact_id ) {
			$request['contact_id'] = $contact_id;
		}

		$payment = $client->create_payment( $request );

		if ( is_wp_error( $payment ) || empty( $payment['checkout_url'] ) ) {
			$message = is_wp_error( $payment ) ? $payment->get_error_message() : 'O PaySuite não devolveu o link de checkout.';

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Registo de falhas de pagamento.
			error_log( 'PaySuite pagamento falhou: ' . $message . ' | referencia=' . $reference . ' | return_url=' . $request['return_url'] . ' | callback_url=' . $request['callback_url'] );

			edd_record_gateway_error( __( 'Erro PaySuite', 'paysuite-edd' ), $message, $payment_id );
			edd_update_payment_status( $payment_id, 'failed' );

			$shown = __( 'O PaySuite recusou o pedido de pagamento. Tente novamente.', 'paysuite-edd' );

			// Em desenvolvimento mostra o motivo real.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				$shown .= ' (' . $message . ')';
			}

			edd_set_error( 'paysuite_error', esc_html( $shown ) );
			edd_send_back_to_checkout( $back );
		}

		// 4. Guardar a ligação com o PaySuite e levar o cliente ao checkout.
		edd_update_payment_meta( $payment_id, '_paysuite_payment_id', (string) ( $payment['id'] ?? '' ) );
		edd_insert_payment_note( $payment_id, 'PaySuite: pagamento criado (' . ( $payment['id'] ?? '' ) . '), referência ' . $reference . '.' );

		edd_empty_cart();

		wp_redirect( $payment['checkout_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- URL externo do PaySuite
		exit;
	}
}
