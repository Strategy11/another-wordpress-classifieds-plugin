<?php
/**
 * @package AWPCP\Tests\Upgrade
 */

use Brain\Monkey\Functions;

/**
 * Tests that migrated media ignore text stored in the image metadata.
 */
class AWPCP_Store_Media_As_Attachments_Image_Metadata_Test extends AWPCP_UnitTestCase {

    /**
     * @since 4.4.13
     */
    public function test_process_item_discards_image_text_metadata_only_during_sideload() {
        $callback       = array( AWPCP_Listing_Attachment_Creator::class, 'discard_image_text_metadata' );
        $listing_id     = wp_rand() + 1;
        $filter_present = false;

        $item = (object) array(
            'id'         => wp_rand() + 1,
            'ad_id'      => wp_rand() + 1,
            'name'       => 'store-media-as-attachmments-test-item.jpg',
            'path'       => 'store-media-as-attachmments-test-item.jpg',
            'mime_type'  => 'image/jpeg',
            'enabled'    => true,
            'status'     => 'Approved',
            'is_primary' => 0,
            'metadata'   => '',
            'created'    => gmdate( 'Y-m-d H:i:s' ),
        );

        $settings = Mockery::mock( 'AWPCP_Settings_API' );
        $settings->shouldReceive( 'get_runtime_option' )->andReturn( WP_TESTS_DATA_DIR . '/upgrade' );

        $wordpress = Mockery::mock( 'AWPCP_WordPress' );
        $wordpress->shouldReceive( 'handle_media_sideload' )
            ->once()
            ->andReturnUsing(
                function () use ( $callback, &$filter_present ) {
                    $filter_present = false !== has_filter( 'wp_read_image_metadata', $callback );
                    return wp_rand() + 1;
                }
            );
        $wordpress->shouldReceive( 'update_post_meta' );

        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'media_handle_upload' )->justReturn( null );
        Functions\when( 'get_temp_dir' )->justReturn( sys_get_temp_dir() . '/' );
        Functions\when( 'wp_unique_filename' )->returnArg( 2 );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'update_post_meta' )->justReturn( true );
        Functions\when( 'add_post_meta' )->justReturn( true );
        Functions\when( 'wp_delete_file' )->justReturn( true );
        Functions\when( 'get_intermediate_image_sizes' )->justReturn( array() );
        Functions\when( 'awpcp_sanitize_file_name' )->returnArg();

        $this->redefine( 'AWPCP_Store_Media_As_Attachments_Upgrade_Task_Handler::get_id_of_associated_listing', Patchwork\always( $listing_id ) );

        $task_handler = new AWPCP_Store_Media_As_Attachments_Upgrade_Task_Handler( $settings, $wordpress, Mockery::mock( 'wpdb' ) );
        $task_handler->process_item( $item, 0 );

        $this->assertTrue( $filter_present );
        $this->assertFalse( has_filter( 'wp_read_image_metadata', $callback ) );
    }
}
