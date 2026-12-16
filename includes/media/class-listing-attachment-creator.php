<?php
/**
 * @package AWPCP\Media
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Constructor for Listing Attachment Creator.
 */
function awpcp_listing_attachment_creator() {
    return new AWPCP_Listing_Attachment_Creator( awpcp_wordpress() );
}

/**
 * Service used to create attachments associated with listings.
 */
class AWPCP_Listing_Attachment_Creator {

    /**
     * @var AWPCP_WordPress
     */
    private $wordpress;

    /**
     * Constructor.
     */
    public function __construct( $wordpress ) {
        $this->wordpress = $wordpress;
    }

    /**
     * Creates an attachment associated with the given listing.
     */
    public function create_attachment( $listing, $file_logic, $allowed_status = AWPCP_Attachment_Status::STATUS_APPROVED ) {
        add_filter( 'wp_read_image_metadata', array( self::class, 'discard_image_text_metadata' ) );

        $attachment_id = $this->wordpress->handle_media_sideload(
            array(
                'name'     => $this->get_name_with_hash( $file_logic->get_real_name(), $file_logic->get_path() ),
                'tmp_name' => $file_logic->get_path(),
            ),
            $listing->ID,
            null // If not null, it will overwrite the post's title.
        );

        remove_filter( 'wp_read_image_metadata', array( self::class, 'discard_image_text_metadata' ) );

        $this->wordpress->update_post_meta( $attachment_id, '_awpcp_enabled', true );
        $this->wordpress->update_post_meta( $attachment_id, '_awpcp_allowed_status', $allowed_status );

        return get_post( $attachment_id );
    }

    /**
     * Keep text from uploaded image metadata out of the attachment's title, content and alt text.
     *
     * @since 4.4.13
     *
     * @param array $meta Image metadata read by core.
     *
     * @return array
     */
    public static function discard_image_text_metadata( $meta ) {
        if ( ! is_array( $meta ) ) {
            return $meta;
        }

        $meta['title']   = '';
        $meta['caption'] = '';
        $meta['alt']     = '';

        return $meta;
    }

    /**
     * @since 4.0.0
     */
    private function get_name_with_hash( $filename, $path ) {
        $pathinfo = awpcp_utf8_pathinfo( $filename );

        $name      = awpcp_sanitize_file_name( $pathinfo['filename'] );
        $extension = $pathinfo['extension'];
        $file_size = filesize( $path );
        $timestamp = microtime();
        $salt      = wp_salt();

        $hash = hash( 'crc32b', "$name-$extension-$file_size-$timestamp-$salt" );

        return "$name-$hash.$extension";
    }
}
