<?php
use PHPUnit\Framework\TestCase;

require_once PAYSUITE_EDD_DIR . 'includes/class-paysuite-edd-currency.php';

class CurrencyTest extends TestCase {

    public function test_acrescenta_mzn(): void {
        $r = PaySuite_EDD_Currency::add_currency( array( 'USD' => 'Dollar' ) );
        $this->assertArrayHasKey( 'MZN', $r );
        $this->assertArrayHasKey( 'USD', $r );
    }

    public function test_nao_substitui_mzn_existente(): void {
        $r = PaySuite_EDD_Currency::add_currency( array( 'MZN' => 'Outro nome' ) );
        $this->assertSame( 'Outro nome', $r['MZN'] );
    }

    public function test_formato_simbolo_antes_e_depois(): void {
        $this->assertSame( 'MT 100', PaySuite_EDD_Currency::format_before( '', 'MZN', '100' ) );
        $this->assertSame( '100 MT', PaySuite_EDD_Currency::format_after( '', 'MZN', '100' ) );
    }
}