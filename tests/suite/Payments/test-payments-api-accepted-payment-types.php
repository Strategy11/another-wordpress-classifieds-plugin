<?php
/**
 * @package AWPCP\Tests\Payments
 */

use Brain\Monkey\Functions;

/**
 * Tests for the payment types accepted in listing orders and renewals.
 */
class AWPCP_PaymentsAPIAcceptedPaymentTypesTest extends AWPCP_UnitTestCase {

    /**
     * @since 4.4.13
     *
     * @dataProvider accepted_payment_types_provider
     *
     * @param int    $freepay               Charge Listing Fee setting.
     * @param int    $credit_system         Enable Credit System setting.
     * @param string $accepted_payment_type Accepted payment type setting.
     * @param array  $expected              Expected accepted payment types.
     */
    public function test_get_accepted_payment_types( $freepay, $credit_system, $accepted_payment_type, $expected ) {
        $this->set_options( $freepay, $credit_system, $accepted_payment_type );

        $this->assertSame( $expected, $this->get_test_subject()->get_accepted_payment_types() );
    }

    /**
     * @since 4.4.13
     *
     * @return array
     */
    public function accepted_payment_types_provider() {
        return array(
            'fees on, credits off, both'    => array( 1, 0, 'both', array( 'money' ) ),
            'fees on, credits off, credits' => array( 1, 0, 'credits', array( 'money' ) ),
            'fees on, credits off, money'   => array( 1, 0, 'money', array( 'money' ) ),
            'fees on, credits on, both'     => array( 1, 1, 'both', array( 'money', 'credits' ) ),
            'fees on, credits on, credits'  => array( 1, 1, 'credits', array( 'credits' ) ),
            'fees off, credits off, both'   => array( 0, 0, 'both', array( 'money', 'credits' ) ),
            'fees off, credits on, credits' => array( 0, 1, 'credits', array( 'credits' ) ),
        );
    }

    /**
     * @since 4.4.13
     */
    public function test_credits_item_is_refused_while_credit_system_is_off() {
        $this->set_options( 1, 0, 'both' );
        Functions\expect( 'awpcp_flash' )->once();

        $transaction  = Phake::mock( 'AWPCP_Payment_Transaction' );
        $payment_term = Phake::mock( 'AWPCP_Fee' );
        Phake::when( $payment_term )->is_suitable_for_transaction( Phake::anyParameters() )->thenReturn( true );

        $this->assertNull( $this->get_test_subject()->set_transaction_item_from_payment_term( $transaction, $payment_term, 'credits' ) );
        Phake::verify( $transaction, Phake::never() )->add_item( Phake::anyParameters() );
    }

    /**
     * @since 4.4.13
     *
     * @param int    $freepay               Charge Listing Fee setting.
     * @param int    $credit_system         Enable Credit System setting.
     * @param string $accepted_payment_type Accepted payment type setting.
     */
    private function set_options( $freepay, $credit_system, $accepted_payment_type ) {
        $options = array(
            'freepay'               => $freepay,
            'enable-credit-system'  => $credit_system,
            'accepted-payment-type' => $accepted_payment_type,
        );

        Functions\when( 'get_awpcp_option' )->alias(
            function ( $name ) use ( $options ) {
                return isset( $options[ $name ] ) ? $options[ $name ] : null;
            }
        );
    }

    /**
     * @since 4.4.13
     *
     * @return AWPCP_PaymentsAPI
     */
    private function get_test_subject() {
        Functions\when( 'is_admin' )->justReturn( false );

        return new AWPCP_PaymentsAPI( Phake::mock( 'AWPCP_Request' ) );
    }
}
