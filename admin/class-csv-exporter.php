<?php
/**
 * CSV import class
 *
 * @package Includes/Admin/CSV Exporter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * CSV export.
 *
 * @since 4.1.0
 */
class AWPCP_CSVExporter {

    const BATCH_SIZE = 20;

    private $settings = array(
        'csv-file-separator'    => ',',
        'time-separator'        => ';',
        'date-separator'        => ';',
        'images-separator'      => ';',
        'category-separator'    => ';',
        'export-images'         => false,
        'include-users'         => false,
        'listing_status'        => 'all',
        'generate-sequence-ids' => false,
    );

    private $settings_api;
    private $wp_filesystem;

    private $workingdir = '';

    private $columns  = array();
    private $listings = array();
    private $exported = 0;
    private $listing;
    private $listing_data;
    private $images_archive;

    public function __construct( $settings, $settings_api, $workingdir = null, $listings = array() ) {
        $this->settings      = array_merge( $this->settings, $settings );
        $this->settings_api  = $settings_api;
        $this->wp_filesystem = awpcp_get_wp_filesystem();

        if ( ! $this->wp_filesystem ) {
            throw new AWPCP_Exception( esc_html__( 'Unable to initialize WordPress file system.', 'another-wordpress-classifieds-plugin' ) );
        }

        $this->setup_columns();
        $this->setup_working_dir( $workingdir );
        $this->get_listings( $listings );
    }

    public function setup_columns() {
        global $awpcp;
        $importer_columns = $awpcp->container['CSVImporterColumns'];
        $this->columns    = $importer_columns->get_supported_columns();
        if ( ! $this->settings['generate-sequence-ids'] ) {
            unset( $this->columns['metadata']['sequence_id'] );
        }

        if ( ! $this->settings['export-images'] ) {
            unset( $this->columns['custom']['images'] );
        }

        if ( ! $this->settings['include-users'] ) {
            unset( $this->columns['post_fields']['username'] );
        }
    }

    /**
     * @throws AWPCP_Exception If unable to create exports directory.
     */
    public function setup_working_dir( $workingdir ) {
        $this->workingdir = $workingdir;

        if ( ! $workingdir ) {
            $direrror      = '';
            $csvexportsdir = self::get_exports_dir();

            if ( $csvexportsdir ) {
                if ( $this->wp_filesystem->is_dir( $csvexportsdir ) || $this->wp_filesystem->mkdir( $csvexportsdir, awpcp_get_dir_chmod() ) ) {
                    $this->protect_exports_dir( $csvexportsdir );

                    $export_id        = wp_generate_password( 32, false );
                    $this->workingdir = $csvexportsdir . DIRECTORY_SEPARATOR . $export_id . DIRECTORY_SEPARATOR;

                    if ( $this->wp_filesystem->mkdir( $this->workingdir, awpcp_get_dir_chmod() ) ) {
                        wp_schedule_single_event( time() + DAY_IN_SECONDS, 'awpcp_csv_export_cleanup', array( $export_id ) );
                    } else {
                        $direrror = _x( 'Could not create a temporary directory for handling this CSV export.', 'admin csv-export', 'another-wordpress-classifieds-plugin' );
                    }
                } else {
                    $direrror = _x( 'Could not create awpcp-csv-exports directory.', 'admin csv-export', 'another-wordpress-classifieds-plugin' );
                }
            }

            if ( $direrror ) {
                /* translators: %s the error. */
                throw new Exception(
                    esc_html(
                        sprintf(
                            // translators: %s is the error message
                            _x( 'Error while creating a temporary directory for CSV export: %s', 'admin csv-export', 'another-wordpress-classifieds-plugin' ),
                            $direrror
                        )
                    )
                );
            }
        }
    }

    /**
     * Prevents direct web access to the exports directory on servers that honor .htaccess files.
     *
     * @since 4.4.12
     *
     * @param string $csvexportsdir Path to the exports directory.
     */
    private function protect_exports_dir( $csvexportsdir ) {
        $htaccess = $csvexportsdir . DIRECTORY_SEPARATOR . '.htaccess';
        $index    = $csvexportsdir . DIRECTORY_SEPARATOR . 'index.php';

        if ( ! $this->wp_filesystem->exists( $htaccess ) ) {
            $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";
            $this->wp_filesystem->put_contents( $htaccess, $rules, awpcp_get_file_chmod() );
        }

        if ( ! $this->wp_filesystem->exists( $index ) ) {
            $this->wp_filesystem->put_contents( $index, "<?php\n// Silence is golden.\n", awpcp_get_file_chmod() );
        }
    }

    /**
     * Returns the path of the directory that holds all CSV exports.
     *
     * @since 4.4.12
     *
     * @return string Empty string if the uploads directory is not available.
     */
    public static function get_exports_dir() {
        $upload_dir = wp_upload_dir();

        if ( $upload_dir['error'] ) {
            return '';
        }

        return rtrim( $upload_dir['basedir'], DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'awpcp-csv-exports';
    }

    /**
     * Returns the working directory of an export from its ID.
     *
     * @since 4.4.12
     *
     * @param string $export_id Export ID.
     *
     * @return string Empty string if the ID is not valid.
     */
    public static function get_export_path( $export_id ) {
        $csvexportsdir = self::get_exports_dir();

        if ( ! $csvexportsdir || ! is_string( $export_id ) || ! preg_match( '/^[A-Za-z0-9]{32}$/D', $export_id ) ) {
            return '';
        }

        return $csvexportsdir . DIRECTORY_SEPARATOR . $export_id . DIRECTORY_SEPARATOR;
    }

    /**
     * Removes the working directory of an export.
     *
     * Used after the file is downloaded and by the awpcp_csv_export_cleanup cron event.
     * The parent exports directory is kept because it holds the access protection files.
     *
     * @since 4.4.12
     *
     * @param string $export_id Export ID.
     */
    public static function delete_export( $export_id ) {
        $workingdir    = self::get_export_path( $export_id );
        $wp_filesystem = awpcp_get_wp_filesystem();

        if ( ! $workingdir ) {
            return;
        }

        wp_clear_scheduled_hook( 'awpcp_csv_export_cleanup', array( $export_id ) );

        if ( $wp_filesystem && $wp_filesystem->is_dir( $workingdir ) ) {
            $wp_filesystem->rmdir( $workingdir, true );
        }
    }

    /**
     * Returns the path of the file generated by an export.
     *
     * @since 4.4.12
     *
     * @param string $export_id Export ID.
     *
     * @return string Empty string if the export or its file does not exist.
     */
    public static function get_export_file( $export_id ) {
        $workingdir    = self::get_export_path( $export_id );
        $wp_filesystem = awpcp_get_wp_filesystem();

        if ( ! $workingdir || ! $wp_filesystem ) {
            return '';
        }

        foreach ( array( 'export.zip', 'export.csv' ) as $filename ) {
            if ( $wp_filesystem->exists( $workingdir . $filename ) ) {
                return $workingdir . $filename;
            }
        }

        return '';
    }

    public function get_listings( $listings ) {
        if ( $listings ) {
            $this->listings = $listings;

            return false;
        }
        switch ( $this->settings['listing_status'] ) {
            case 'publish+disabled':
                $post_status = array( 'publish', 'disabled', 'pending' );
                break;
            case 'publish':
                $post_status = 'publish';
                break;
            case 'all':
            default:
                $post_status = array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'disabled' );
                break;
        }

        $this->listings = get_posts(
            array(
                'post_status'    => $post_status,
                'posts_per_page' => - 1,
                'post_type'      => AWPCP_LISTING_POST_TYPE,
                'fields'         => 'ids',
            )
        );
    }

    /**
     * Restores an export from the state sent back by the browser.
     *
     * @since 4.1.0
     * @since 4.4.12 Only accepts working directories inside the exports directory.
     *
     * @param array $state Export state.
     *
     * @throws AWPCP_Exception If the working directory is not a valid export directory.
     *
     * @return AWPCP_CSVExporter
     */
    public static function &from_state( $state ) {
        $export_id  = is_string( $state['workingdir'] ) ? basename( $state['workingdir'] ) : '';
        $workingdir = self::get_export_path( $export_id );

        if ( ! $workingdir ) {
            throw new AWPCP_Exception( esc_html_x( 'Could not decode export state information.', 'admin csv-export', 'another-wordpress-classifieds-plugin' ) );
        }

        $export           = new self( $state['settings'], awpcp_settings_api(), $workingdir, (array) $state['listings'] );
        $export->exported = abs( intval( $state['exported'] ) );

        return $export;
    }

    public function get_state() {
        return array(
            'settings'   => $this->settings,
            'columns'    => array_keys( $this->columns ),
            'workingdir' => $this->workingdir,
            'listings'   => $this->listings,
            'exported'   => $this->exported,
            'filesize'   => $this->wp_filesystem->exists( $this->get_file_path() ) ? $this->wp_filesystem->size( $this->get_file_path() ) : 0,
            'done'       => $this->is_done(),
        );
    }

    public function cleanup() {
        self::delete_export( $this->get_export_id() );
    }

    public function advance() {
        if ( $this->is_done() ) {
            return;
        }

        $csv_file_path = $this->workingdir . 'export.csv';
        $csv_content   = '';

        // Read existing content if file exists
        if ( $this->wp_filesystem->exists( $csv_file_path ) ) {
            $csv_content = $this->wp_filesystem->get_contents( $csv_file_path );
        }

        // Write header as first line.
        if ( $this->exported === 0 ) {
            $csv_content .= $this->prepare_header( $this->header() );
        }

        $nextlistings = array_slice( $this->listings, $this->exported, self::BATCH_SIZE );

        foreach ( $nextlistings as $listing_id ) {
            $this->listing = get_post( $listing_id );
            $data          = $this->extract_data();
            if ( $data ) {
                $content      = implode( $this->settings['csv-file-separator'], $data );
                $csv_content .= $this->prepare_content( $content );
            }

            ++$this->exported;
        }

        // Write all content to file
        $this->wp_filesystem->put_contents( $csv_file_path, $csv_content, awpcp_get_file_chmod() );

        if ( $this->is_done() ) {
            if ( $this->wp_filesystem->exists( $this->workingdir . 'images.zip' ) ) {
                $zip = $this->get_pclzip_instance( $this->workingdir . 'export.zip' );

                $files   = array();
                $files[] = $this->workingdir . 'export.csv';
                $files[] = $this->workingdir . 'images.zip';

                $zip->create( implode( ',', $files ), PCLZIP_OPT_REMOVE_ALL_PATH );

                $this->wp_filesystem->delete( $this->workingdir . 'export.csv' );
                $this->wp_filesystem->delete( $this->workingdir . 'images.zip' );
            }
        }
    }


    protected function get_pclzip_instance( $path ) {
        if ( ! class_exists( 'PclZip' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constant defined by the bundled PclZip library to choose its temp directory.
            define( 'PCLZIP_TEMPORARY_DIR', $this->workingdir );
            require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
        }

        return new PclZip( $path );
    }

    public function is_done() {
        return $this->exported === count( $this->listings );
    }

    private function prepare_header( $header ) {
        $bom = "\xEF\xBB\xBF"; /* UTF-8 BOM */

        return $bom . $header . "\n";
    }

    private function prepare_content( $content ) {
        // remove line break to avoid empty line on last write.
        if ( $this->exported !== count( $this->listings ) - 1 ) {
            $content = $content . "\n";
        }

        return $content;
    }

    public function get_file_path() {
        if ( $this->wp_filesystem->exists( $this->workingdir . 'export.zip' ) ) {
            return $this->workingdir . 'export.zip';
        }

        return $this->workingdir . 'export.csv';
    }

    /**
     * @since 4.4.12
     *
     * @return string
     */
    public function get_export_id() {
        return basename( untrailingslashit( $this->workingdir ) );
    }

    /**
     * Returns the URL of the admin-only handler that streams the export file.
     *
     * @since 4.1.0
     * @since 4.4.12 Returns the download handler URL instead of a public uploads URL.
     *
     * @return string
     */
    public function get_file_url() {
        return add_query_arg(
            array(
                'action'   => 'awpcp-csv-export-download',
                'export'   => $this->get_export_id(),
                '_wpnonce' => wp_create_nonce( 'awpcp-csv-export-download' ),
            ),
            admin_url( 'admin-ajax.php' )
        );
    }

    /**
     * @return string
     */
    private function header() {
        $out     = '';
        $columns = $this->columns;
        foreach ( $columns as $colname => &$col ) {
            if ( empty( $col['name'] ) ) {
                // These labels are nested, so go another level.
                foreach ( $col as $colname2 => &$col2 ) {
                    $out .= $colname2;
                    $out .= $this->settings['csv-file-separator'];
                }
            } else {
                $out .= $colname;
                $out .= $this->settings['csv-file-separator'];
            }
        }

        $out = substr( $out, 0, - 1 );

        return $out;
    }

    private function prepare_images() {
        $images        = array();
        $image_objects = get_attached_media( 'image', $this->listing->ID );
        if ( count( $image_objects ) > 0 ) {
            $upload_dir = wp_upload_dir();

            foreach ( $image_objects as $image ) {
                $img_meta = wp_get_attachment_metadata( $image->ID );

                if ( empty( $img_meta['file'] ) ) {
                    continue;
                }

                $img_path = realpath( $upload_dir['basedir'] . DIRECTORY_SEPARATOR . $img_meta['file'] );

                if ( ! $this->wp_filesystem->is_readable( $img_path ) ) {
                    continue;
                }

                $this->images_archive = $this->images_archive === null ? $this->get_pclzip_instance( $this->workingdir . 'images.zip' ) : $this->images_archive;
                $success              = $this->images_archive->add( $img_path, PCLZIP_OPT_REMOVE_ALL_PATH );
                if ( $success ) {
                    $images[] = basename( $img_path );
                }
            }
        }

        return implode( $this->settings['images-separator'], $images );
    }

    private function prepare_categories() {
        $categories = get_the_terms( $this->listing->ID, AWPCP_CATEGORY_TAXONOMY );
        $term_array = array();
        foreach ( $categories as $category ) {
            $term_array[] = $category->name;
        }

        return implode( $this->settings['category-separator'], $term_array );
    }

    /**
     * @param array $column field information.
     * Processing for date and extra fields values.
     *
     * @return string
     */
    private function prepare_meta_value( $column ) {
        $value = get_post_meta( $this->listing->ID, $column['name'], true );

        if ( $column['name'] === '_awpcp_start_date' || $column['name'] === '_awpcp_end_date' ) {
            $value  = date_create( $value );
            $format = apply_filters( 'awpcp_export_date_format', 'Y-m-d H:i:s' );
            $value  = date_format( $value, $format );
        }

        if ( $column['name'] === '_awpcp_sequence_id' ) {
            if ( ! $value ) {
                $sequence_id = "awpcp-{$this->listing->ID}";
                update_post_meta( $this->listing->ID, $column['name'], $sequence_id );
                $value = $sequence_id;
            }
        }

        if ( $column['description'] === 'Select Multiple' || $column['description'] === 'Checkbox' ) {
            $value = is_array( $value ) ? implode( ';', $value ) : '';
        }

        return $value;
    }

    /**
     * @return array|bool
     */
    private function extract_data() {
        global $awpcp;
        $this->listing_data = $awpcp->container['FormFieldsData']->get_stored_data( $this->listing );
        if ( ! $this->listing ) {
            return false;
        }

        $data = array();

        foreach ( $this->columns as $column_type => $columns ) {

            foreach ( $columns as $column_name => $column ) {
                $value = '';

                switch ( $column_type ) {
                    case 'post_fields':
                        $value = $this->listing->{$column['name']};
                        if ( $column['name'] === 'post_author' ) {
                            $author = get_userdata( $value );
                            $value  = $author ? $author->user_login : '';
                        }
                        break;
                    case 'terms':
                        $value = $this->prepare_categories();
                        break;
                    case 'metadata':
                        $value = $this->prepare_meta_value( $column );
                        break;
                    case 'region_fields':
                        $value = isset( $this->listing_data['regions'][0][ $column_name ] ) ? $this->listing_data['regions'][0][ $column_name ] : '';
                        break;
                    case 'custom':
                        if ( $column_name === 'images' ) {
                            $value = $this->prepare_images();
                            break;
                        }
                }

                if ( ! is_string( $value ) && ! is_array( $value ) ) {
                    $value = strval( $value );
                }

                $data[ $column_name ] = '"' . str_replace( '"', '""', $value ) . '"';
            }
        }

        return $data;
    }
}
