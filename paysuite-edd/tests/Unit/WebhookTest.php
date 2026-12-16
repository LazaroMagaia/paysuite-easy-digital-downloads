<?php
use PHPUnit\Framework\TestCase;

require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-settings.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-gateway.php';
require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-webhook.php';

class WebhookTest extends TestCase {

    const SECRET = 'segredo';
    const REF    = 'EDD12XaB3dE9fG';

    protected function setUp(): void {
        $GLOBALS['paysuite_options'] = array( 'paysuite_webhook_secret' => self::SECRET );
        $GLOBALS['paysuite_meta']    = array( 12 => array( '_paysuite_reference' => self::REF ) );
        EDD_Payment::$items          = array();
    }

    private function payment( string $status = 'pending' ): EDD_Payment {
        $p         = new EDD_Payment();
        $p->ID     = 12;
        $p->status = $status;
        $p->total  = 50.0;
        EDD_Payment::$items[12] = $p;
        return $p;
    }

    private function send( array $payload, string $secret = self::SECRET ) {
        $raw = json_encode( $payload );
        $sig = hash_hmac( 'sha256', $raw, $secret );
        return PaySuite_EDD_Webhook::handle( new WP_REST_Request( $raw, array( 'X-Signature' => $sig ) ) );
    }

    private function event( string $event, array $extra = array(), string $ref = self::REF ): array {
        return array( 'event' => $event, 'data' => array_merge( array( 'id' => 'pay_1', 'amount' => 50, 'reference' => $ref ), $extra ) );
    }

    public function test_sem_segredo_configurado_devolve_500(): void {
        $GLOBALS['paysuite_options'] = array();
        $this->payment();
        $this->assertSame( 500, $this->send( $this->event( 'payment.success' ) )->get_status() );
    }

    public function test_assinatura_invalida_devolve_401_e_nao_altera_compra(): void {
        $p = $this->payment();
        $r = $this->send( $this->event( 'payment.success' ), 'segredo-errado' );
        $this->assertSame( 401, $r->get_status() );
        $this->assertSame( 'pending', $p->status );
    }

    public function test_assinatura_com_prefixo_sha256_e_aceite(): void {
        $p   = $this->payment();
        $raw = json_encode( $this->event( 'payment.success' ) );
        $sig = 'sha256=' . hash_hmac( 'sha256', $raw, self::SECRET );
        $r   = PaySuite_EDD_Webhook::handle( new WP_REST_Request( $raw, array( 'X-Signature' => $sig ) ) );
        $this->assertSame( 200, $r->get_status() );
        $this->assertSame( 'complete', $p->status );
    }

    public function test_payload_invalido_devolve_400(): void {
        $raw = 'nao-e-json';
        $sig = hash_hmac( 'sha256', $raw, self::SECRET );
        $r   = PaySuite_EDD_Webhook::handle( new WP_REST_Request( $raw, array( 'X-Signature' => $sig ) ) );
        $this->assertSame( 400, $r->get_status() );
    }

    public function test_payment_success_conclui_compra_e_guarda_transaction_id(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.success' ) );
        $this->assertSame( 'complete', $p->status );
        $this->assertSame( 'pay_1', $p->transaction_id );
        $this->assertSame( 1, $p->saves );
    }

    public function test_webhook_repetido_e_idempotente(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.success' ) );
        $this->send( $this->event( 'payment.success' ) );
        $this->assertSame( 1, $p->saves );
        $this->assertCount( 1, $p->notes );
    }

    public function test_compra_ja_publicada_conta_como_concluida(): void {
        $p = $this->payment( 'publish' );
        $this->send( $this->event( 'payment.success' ) );
        $this->assertSame( 0, $p->saves );
    }

    public function test_valor_diferente_e_ignorado(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.success', array( 'amount' => 99 ) ) );
        $this->assertSame( 'pending', $p->status );
        $this->assertSame( 0, $p->saves );
        $this->assertCount( 1, $p->notes );
    }

    public function test_valor_igual_e_aceite(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.success', array( 'amount' => '50.00' ) ) );
        $this->assertSame( 'complete', $p->status );
    }

    public function test_payment_failed_marca_falhada(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.failed' ) );
        $this->assertSame( 'failed', $p->status );
    }

    public function test_failed_nunca_baixa_compra_concluida(): void {
        $p = $this->payment( 'complete' );
        $this->send( $this->event( 'payment.failed' ) );
        $this->assertSame( 'complete', $p->status );
        $this->assertSame( 0, $p->saves );
    }

    public function test_referencia_diferente_da_guardada_nao_altera_compra(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.success', array(), 'EDD12XZZZZZZZZ' ) );
        $this->assertSame( 'pending', $p->status );
    }

    public function test_referencia_em_formato_desconhecido_e_ignorada(): void {
        $p = $this->payment();
        $r = $this->send( $this->event( 'payment.success', array(), 'OUTRA-REF' ) );
        $this->assertSame( 200, $r->get_status() );
        $this->assertSame( 'pending', $p->status );
    }

    public function test_compra_de_outro_gateway_e_ignorada(): void {
        $p          = $this->payment();
        $p->gateway = 'stripe';
        $this->send( $this->event( 'payment.success' ) );
        $this->assertSame( 'pending', $p->status );
    }

    public function test_return_url_e_curto_sem_query_e_com_token_assinado(): void {
        $url = PaySuite_EDD_Webhook::return_url( 12 );
        $this->assertStringNotContainsString( '?', $url );
        $this->assertMatchesRegularExpression( '#/return/12-[a-f0-9]{20}$#', $url );
    }

    public function test_callback_url_por_defeito_usa_o_url_do_site(): void {
        $this->assertSame(
            'https://example.test/wp-json/paysuite-edd/v1/webhook',
            PaySuite_EDD_Webhook::callback_url()
        );
    }

    public function test_sem_valor_nao_conclui(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.success', array( 'amount' => null ) ) );
        $this->assertSame( 'pending', $p->status );
    }

    public function test_compra_noutra_moeda_nao_conclui(): void {
        $p           = $this->payment();
        $p->currency = 'USD';
        $this->send( $this->event( 'payment.success' ) );
        $this->assertSame( 'pending', $p->status );
    }

    public function test_webhook_noutra_moeda_nao_conclui(): void {
        $p = $this->payment();
        $this->send( $this->event( 'payment.success', array( 'currency' => 'USD' ) ) );
        $this->assertSame( 'pending', $p->status );
    }

    public function test_compra_reembolsada_nao_volta_a_concluida(): void {
        $p = $this->payment( 'refunded' );
        $this->send( $this->event( 'payment.success' ) );
        $this->assertSame( 'refunded', $p->status );
    }
}
