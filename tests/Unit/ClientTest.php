<?php
use PHPUnit\Framework\TestCase;

require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-client.php';

class ClientTest extends TestCase {

    protected function setUp(): void {
        $GLOBALS['paysuite_http_calls'] = array();
    }

    private function http( int $code, array $json ): void {
        $GLOBALS['paysuite_http'] = function () use ( $code, $json ) {
            return array( 'code' => $code, 'body' => json_encode( $json ) );
        };
    }

    public function test_sem_token_devolve_erro(): void {
        $r = ( new PaySuite_EDD_Client( '' ) )->create_payment( array() );
        $this->assertInstanceOf( WP_Error::class, $r );
        $this->assertSame( 'paysuite_no_token', $r->get_error_code() );
        $this->assertCount( 0, $GLOBALS['paysuite_http_calls'] );
    }

    public function test_create_payment_devolve_data_e_envia_bearer(): void {
        $this->http( 200, array( 'status' => 'success', 'data' => array( 'id' => 'p1', 'checkout_url' => 'https://pay/x' ) ) );

        $r = ( new PaySuite_EDD_Client( 'tok' ) )->create_payment( array( 'amount' => '10.00' ) );

        $this->assertSame( 'https://pay/x', $r['checkout_url'] );
        $call = $GLOBALS['paysuite_http_calls'][0];
        $this->assertSame( 'https://paysuite.tech/api/v1/payments', $call['url'] );
        $this->assertSame( 'POST', $call['args']['method'] );
        $this->assertSame( 'Bearer tok', $call['args']['headers']['Authorization'] );
    }

    public function test_http_erro_devolve_wp_error_com_mensagem(): void {
        $this->http( 422, array( 'status' => 'error', 'message' => 'Referência repetida' ) );

        $r = ( new PaySuite_EDD_Client( 'tok' ) )->create_payment( array() );

        $this->assertInstanceOf( WP_Error::class, $r );
        $this->assertSame( 'Referência repetida', $r->get_error_message() );
    }

    public function test_envelope_status_error_com_http_200_e_erro(): void {
        $this->http( 200, array( 'status' => 'error', 'message' => 'Falhou' ) );

        $r = ( new PaySuite_EDD_Client( 'tok' ) )->create_payment( array() );

        $this->assertInstanceOf( WP_Error::class, $r );
    }

    public function test_resposta_nao_json_e_erro(): void {
        $GLOBALS['paysuite_http'] = function () {
            return array( 'code' => 500, 'body' => '<html>erro</html>' );
        };

        $r = ( new PaySuite_EDD_Client( 'tok' ) )->create_payment( array() );

        $this->assertSame( 'paysuite_bad_response', $r->get_error_code() );
    }

    public function test_find_contact_compara_email_sem_distinguir_maiusculas(): void {
        $this->http( 200, array( 'data' => array(
            array( 'id' => 'c1', 'email' => 'outro@x.com' ),
            array( 'id' => 'c2', 'email' => 'Joao@Teste.com' ),
        ) ) );

        $id = ( new PaySuite_EDD_Client( 'tok' ) )->find_contact_by_email( 'joao@teste.com' );

        $this->assertSame( 'c2', $id );
    }

    public function test_get_or_create_contact_reutiliza_existente(): void {
        $this->http( 200, array( 'data' => array( array( 'id' => 'c9', 'email' => 'a@b.com' ) ) ) );

        $id = ( new PaySuite_EDD_Client( 'tok' ) )->get_or_create_contact( 'Ana', 'a@b.com' );

        $this->assertSame( 'c9', $id );
        $this->assertCount( 1, $GLOBALS['paysuite_http_calls'] ); // só a pesquisa, sem POST
    }

    public function test_get_or_create_contact_cria_quando_nao_existe(): void {
        $n                        = 0;
        $GLOBALS['paysuite_http'] = function () use ( &$n ) {
            $n++;
            $body = 1 === $n
                ? array( 'data' => array() )
                : array( 'data' => array( 'id' => 'novo' ) );
            return array( 'code' => 200, 'body' => json_encode( $body ) );
        };

        $id = ( new PaySuite_EDD_Client( 'tok' ) )->get_or_create_contact( 'Ana', 'a@b.com' );

        $this->assertSame( 'novo', $id );
        $post = json_decode( $GLOBALS['paysuite_http_calls'][1]['args']['body'], true );
        $this->assertSame( 'Ana', $post['name'] );
        $this->assertSame( 'a@b.com', $post['email'] );
        $this->assertArrayNotHasKey( 'phone', $post ); // o EDD não envia telefone
    }
}