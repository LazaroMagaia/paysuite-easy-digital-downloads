<?php
defined( 'ABSPATH' ) || exit;

class PaySuite_EDD_Webhook {

	const ROUTE_NAMESPACE = 'paysuite-edd/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * URL que o PaySuite chama. Se PAYSUITE_EDD_PUBLIC_URL estiver definida
	 * (ex.: URL do ngrok), usa-a; senão usa o URL normal do site.
	 */
	public static function callback_url(): string {
		$path = '/wp-json/' . self::ROUTE_NAMESPACE . '/webhook';

		if ( defined( 'PAYSUITE_EDD_PUBLIC_URL' ) && PAYSUITE_EDD_PUBLIC_URL ) {
			return untrailingslashit( PAYSUITE_EDD_PUBLIC_URL ) . $path;
		}

		return rest_url( self::ROUTE_NAMESPACE . '/webhook' );
	}

	/**
	 * URL curto e sem query string para onde o PaySuite devolve o cliente.
	 * Redireciona depois para a página de confirmação do EDD.
	 */
	public static function return_url( int $payment_id ): string {
		return rest_url( self::ROUTE_NAMESPACE . '/return/' . self::return_token( $payment_id ) );
	}

	private static function return_token( int $payment_id ): string {
		$hash = hash_hmac( 'sha256', 'paysuite-edd-return|' . $payment_id, wp_salt( 'auth' ) );

		return $payment_id . '-' . substr( $hash, 0, 20 );
	}

	public static function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true', // a autenticação é a assinatura HMAC
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/return/(?P<token>[0-9]+-[a-f0-9]{20})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_return' ),
				'permission_callback' => '__return_true', // a autenticação é o token assinado
			)
		);
	}

	/**
	 * O cliente volta do PaySuite: leva-o para a confirmação da compra no EDD.
	 */
	public static function handle_return( WP_REST_Request $request ) {
		$token = (string) $request->get_param( 'token' );
		$parts = explode( '-', $token, 2 );

		$payment_id = (int) $parts[0];
		$target     = home_url( '/' );

		if ( $payment_id > 0 && hash_equals( self::return_token( $payment_id ), $token ) ) {
			$target = edd_get_success_page_uri();
			$key    = edd_get_payment_key( $payment_id );

			if ( $key ) {
				$target = add_query_arg( 'payment_key', $key, $target );
			}
		}

		wp_safe_redirect( $target );
		exit;
	}

	public static function handle( WP_REST_Request $request ) {
		$raw    = $request->get_body();
		$secret = PaySuite_EDD_Settings::webhook_secret();

		if ( '' === $secret ) {
			return new WP_REST_Response( array( 'message' => 'Segredo do webhook não configurado.' ), 500 );
		}

		// 1. Validar a assinatura sobre o corpo bruto.
		$signature = (string) $request->get_header( 'x_signature' );
		$signature = preg_replace( '/^sha256=/i', '', trim( $signature ) );
		$expected  = hash_hmac( 'sha256', $raw, $secret );

		if ( '' === $signature || ! hash_equals( $expected, $signature ) ) {
			return new WP_REST_Response( array( 'message' => 'Assinatura inválida.' ), 401 );
		}

		// 2. Ler o evento.
		$payload = json_decode( $raw, true );

		if ( ! is_array( $payload ) ) {
			return new WP_REST_Response( array( 'message' => 'Payload inválido.' ), 400 );
		}

		$event = (string) ( $payload['event'] ?? '' );
		$data  = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : $payload;

		$reference   = (string) ( $data['reference'] ?? '' );
		$paysuite_id = (string) ( $data['id'] ?? '' );

		// 3. Encontrar a compra pela referência (EDD + id + X + 8 caracteres).
		if ( ! preg_match( '/^EDD(\d+)X[A-Za-z0-9]{8}$/', $reference, $m ) ) {
			return new WP_REST_Response( array( 'message' => 'Referência desconhecida.' ), 200 );
		}

		$payment = edd_get_payment( (int) $m[1] );

		if ( ! $payment || PaySuite_EDD_Gateway::ID !== $payment->gateway ) {
			return new WP_REST_Response( array( 'message' => 'Compra não encontrada.' ), 200 );
		}

		// A referência recebida tem de ser a que guardámos nesta compra.
		$stored = (string) edd_get_payment_meta( $payment->ID, '_paysuite_reference', true );

		if ( '' === $stored || ! hash_equals( $stored, $reference ) ) {
			return new WP_REST_Response( array( 'message' => 'Referência não corresponde.' ), 200 );
		}

		$is_complete = in_array( $payment->status, array( 'complete', 'publish' ), true );

		// 4. Aplicar o evento (idempotente: repetir o webhook não faz mal).
		if ( 'payment.success' === $event ) {
			// Uma compra reembolsada nunca volta a concluída.
			if ( 'refunded' === $payment->status ) {
				return new WP_REST_Response( array( 'message' => 'Compra reembolsada.' ), 200 );
			}

			// A compra tem de estar em MZN. O webhook do PaySuite não envia a moeda; se vier, é validada.
			if ( 'MZN' !== $payment->currency || ( isset( $data['currency'] ) && 'MZN' !== strtoupper( (string) $data['currency'] ) ) ) {
				$payment->add_note( 'PaySuite: moeda diferente de MZN. Compra não concluída; verifique.' );

				return new WP_REST_Response( array( 'message' => 'Moeda diferente.' ), 200 );
			}

			// O valor é obrigatório e tem de ser igual ao da compra (comparação em centavos).
			if ( ! isset( $data['amount'] ) || ! is_numeric( $data['amount'] )
				|| (int) round( (float) $data['amount'] * 100 ) !== (int) round( (float) $payment->total * 100 ) ) {
				$payment->add_note( 'PaySuite: valor em falta ou diferente do da compra. Compra não concluída; verifique.' );

				return new WP_REST_Response( array( 'message' => 'Valor diferente.' ), 200 );
			}

			if ( ! $is_complete ) {
				$payment->status = 'complete';

				if ( '' !== $paysuite_id ) {
					$payment->transaction_id = $paysuite_id;
				}

				$payment->add_note( 'PaySuite: pagamento confirmado (' . $paysuite_id . ').' );
				$payment->save();
			}
		} elseif ( 'payment.failed' === $event ) {
			// Nunca baixar uma compra já concluída para falhada.
			if ( ! $is_complete && 'failed' !== $payment->status ) {
				$payment->status = 'failed';
				$payment->add_note( 'PaySuite: pagamento falhou (' . $paysuite_id . ').' );
				$payment->save();
			}
		}

		return new WP_REST_Response( array( 'message' => 'OK' ), 200 );
	}
}
