<?php
/**
 * @package AWPCP\Tests\Listings
 */

use Brain\Monkey\Functions;

/**
 * Tests for the transactions used to pay for new listings.
 */
class AWPCP_ListingsPaymentTransactionsTest extends AWPCP_UnitTestCase {

    /**
     * @since x.x
     *
     * @dataProvider transaction_listing_provider
     *
     * @param string   $context                The purpose of the transaction.
     * @param int|null $transaction_listing_id The listing associated with the transaction.
     * @param bool     $expected               Whether the transaction should be returned.
     */
    public function test_transaction_is_only_returned_for_its_own_listing( $context, $transaction_listing_id, $expected ) {
        $transaction = $this->create_transaction();
        $transaction->set( 'context', $context );
        $transaction->set( 'ad-id', $transaction_listing_id );

        $payments = Mockery::mock( 'AWPCP_PaymentsAPI' );
        $payments->shouldReceive( 'get_transaction' )->andReturn( $transaction );

        $listings_transactions = new AWPCP_ListingsPaymentTransactions( $payments );
        $result                = $listings_transactions->get_current_transaction_for_listing( (object) array( 'ID' => 17 ) );

        $this->assertSame( $expected, $result === $transaction );
    }

    /**
     * @since x.x
     *
     * @return array
     */
    public function transaction_listing_provider() {
        return array(
            'same listing'        => array( 'place-ad', 17, true ),
            'another listing'     => array( 'place-ad', 18, false ),
            'no listing'          => array( 'place-ad', null, false ),
            'renewal transaction' => array( 'renew-ad', 17, false ),
        );
    }

    /**
     * @since x.x
     */
    public function test_checkout_is_refused_when_payment_term_was_not_added() {
        $payments = Mockery::mock( 'AWPCP_PaymentsAPI' );
        $payments->shouldReceive( 'set_transaction_item_from_payment_term' )->once();
        $payments->shouldNotReceive( 'set_transaction_credit_plan' );

        $data = array(
            'categories'   => array( 1 ),
            'payment_term' => (object) array(
                'type' => 'fee',
                'id'   => 2,
            ),
            'payment_type' => 'unknown',
            'user_id'      => 7,
        );

        $this->expectException( 'AWPCP_Exception' );

        $listings_transactions = new AWPCP_ListingsPaymentTransactions( $payments );
        $listings_transactions->prepare_transaction_for_checkout( $this->create_transaction(), $data );
    }

    /**
     * @since x.x
     */
    public function test_removing_items_removes_the_credit_plan_and_payment_status() {
        $transaction = $this->create_transaction();
        $transaction->set( 'credit-plan', 3 );
        $transaction->add_item( 3, 'Credits', '', AWPCP_Payment_Transaction::PAYMENT_TYPE_MONEY, 49 );
        $transaction->payment_status = AWPCP_Payment_Transaction::PAYMENT_STATUS_NOT_REQUIRED;

        $transaction->remove_all_items();

        $this->assertSame( array(), $transaction->get_items() );
        $this->assertNull( $transaction->get( 'credit-plan' ) );
        $this->assertNull( $transaction->payment_status );
    }

    /**
     * @since x.x
     *
     * @return AWPCP_Payment_Transaction
     */
    private function create_transaction() {
        Functions\when( 'awpcp_current_user_is_admin' )->justReturn( false );
        Functions\when( 'maybe_unserialize' )->returnArg();

        return new AWPCP_Payment_Transaction( array( 'id' => 'transaction-id' ) );
    }
}
