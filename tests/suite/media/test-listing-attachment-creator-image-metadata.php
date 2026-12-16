<?php
/**
 * @package AWPCP\Tests\Media
 */

use Brain\Monkey\Functions;

/**
 * Tests that listing attachments ignore text stored in the image metadata.
 */
class AWPCP_Listing_Attachment_Creator_Image_Metadata_Test extends AWPCP_UnitTestCase {

    /**
     * @since 4.4.13
     */
    public function test_discard_image_text_metadata_blanks_title_caption_and_alt() {
        $meta = array(
            'title'       => 'T',
            'caption'     => 'C',
            'alt'         => 'A',
            'credit'      => 'Someone',
            'orientation' => 6,
        );

        $result = AWPCP_Listing_Attachment_Creator::discard_image_text_metadata( $meta );

        $this->assertSame( '', $result['title'] );
        $this->assertSame( '', $result['caption'] );
        $this->assertSame( '', $result['alt'] );
        $this->assertSame( 'Someone', $result['credit'] );
        $this->assertSame( 6, $result['orientation'] );
    }

    /**
     * @since 4.4.13
     */
    public function test_discard_image_text_metadata_returns_non_array_unchanged() {
        $this->assertFalse( AWPCP_Listing_Attachment_Creator::discard_image_text_metadata( false ) );
    }

    /**
     * @since 4.4.13
     */
    public function test_create_attachment_discards_image_text_metadata_only_during_sideload() {
        $callback       = array( AWPCP_Listing_Attachment_Creator::class, 'discard_image_text_metadata' );
        $listing        = (object) array( 'ID' => wp_rand() + 1 );
        $attachment_id  = wp_rand() + 1;
        $file_path      = WP_TESTS_DATA_DIR . '/upgrade/store-media-as-attachmments-test-item.jpg';
        $filter_present = false;

        $file_logic = Mockery::mock( 'AWPCP_UploadedFileLogic' );
        $file_logic->shouldReceive( 'get_real_name' )->andReturn( 'photo.jpg' );
        $file_logic->shouldReceive( 'get_path' )->andReturn( $file_path );

        $wordpress = Mockery::mock( 'AWPCP_WordPress' );
        $wordpress->shouldReceive( 'handle_media_sideload' )
            ->once()
            ->andReturnUsing(
                function () use ( $callback, $attachment_id, &$filter_present ) {
                    $filter_present = false !== has_filter( 'wp_read_image_metadata', $callback );
                    return $attachment_id;
                }
            );
        $wordpress->shouldReceive( 'update_post_meta' );

        Functions\when( 'awpcp_sanitize_file_name' )->returnArg();
        Functions\when( 'wp_salt' )->justReturn( 'salt' );
        Functions\when( 'get_post' )->justReturn( (object) array( 'ID' => $attachment_id ) );

        $creator = new AWPCP_Listing_Attachment_Creator( $wordpress );
        $creator->create_attachment( $listing, $file_logic );

        $this->assertTrue( $filter_present );
        $this->assertFalse( has_filter( 'wp_read_image_metadata', $callback ) );
    }
}
