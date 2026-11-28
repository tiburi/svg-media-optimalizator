<?php
/**
 * Plugin Name:       SVG Media & Optimizer
 * Description:       Upload SVGs to the Media Library with security sanitizing, one-click SVG compression and fill/stroke → currentColor conversion (for icons you can recolor in Elementor).
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            tjm6f6a20696fef
 * Author URI:        https://profiles.wordpress.org/tjm6f6a20696fef/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       svg-media-optimalizator
 * Domain Path:       /languages
 *
 * @package SVG_Media_Optimalizator
 */

defined( 'ABSPATH' ) || exit;

define( 'SVGMO_VERSION', '1.2.0' );
define( 'SVGMO_FILE', __FILE__ );
define( 'SVGMO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SVGMO_URL', plugin_dir_url( __FILE__ ) );

require_once SVGMO_DIR . 'vendor-prefixed/autoload.php';
require_once SVGMO_DIR . 'includes/class-svgmo-sanitizer.php';
require_once SVGMO_DIR . 'includes/class-svgmo-processor.php';
require_once SVGMO_DIR . 'includes/class-svgmo-admin.php';

/**
 * Main plugin class.
 */
final class SVG_Media_Optimalizator {

	const OPTION      = 'svgmo_options';
	const META_BACKUP = '_svgmo_original';

	/**
	 * Singleton instance.
	 *
	 * @var self
	 */
	private static $instance;

	/**
	 * Returns the singleton instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_bundled_translations' ) );
		add_filter( 'upload_mimes', array( $this, 'upload_mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'check_filetype' ), 10, 5 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'prefilter' ) );
		add_action( 'add_attachment', array( $this, 'auto_process' ) );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'generate_metadata' ), 10, 2 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'prepare_for_js' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'image_src' ), 10, 4 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'no_srcset' ), 10, 5 );

		if ( is_admin() ) {
			new SVGMO_Admin( $this );
		}
	}

	/**
	 * Loads the bundled translation only as a fallback, when no language pack
	 * from translate.wordpress.org is installed for the current locale.
	 */
	public function load_bundled_translations() {
		$domain = 'svg-media-optimalizator';
		$file   = SVGMO_DIR . 'languages/' . $domain . '-' . determine_locale() . '.mo';
		if ( ! is_textdomain_loaded( $domain ) && is_readable( $file ) ) {
			load_textdomain( $domain, $file );
		}
	}

	/* -------------------------------------------------------------------------
	 * Settings
	 * ---------------------------------------------------------------------- */

	/**
	 * Default options.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'admins_only'       => 0,
			'auto_optimize'     => 0,
			'auto_currentcolor' => 0,
			'cc_fill'           => 1,
			'cc_stroke'         => 1,
			'precision'         => 3,
			'remove_title_desc' => 0,
		);
	}

	/**
	 * Saved options merged with defaults.
	 *
	 * @return array
	 */
	public static function options() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Whether the current user may upload SVG files.
	 *
	 * @return bool
	 */
	public static function user_can_upload_svg() {
		$opts = self::options();
		$cap  = $opts['admins_only'] ? 'manage_options' : 'upload_files';
		return (bool) apply_filters( 'svgmo_user_can_upload', current_user_can( $cap ) );
	}

	/* -------------------------------------------------------------------------
	 * File system helpers
	 * ---------------------------------------------------------------------- */

	/**
	 * Returns an initialized WP_Filesystem instance, or null.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	public static function fs() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem ? $wp_filesystem : null;
	}

	/**
	 * Reads a local file.
	 *
	 * @param string $path Absolute path.
	 * @return string|false
	 */
	public static function read_file( $path ) {
		$fs = self::fs();
		return ( $fs && $path && $fs->exists( $path ) ) ? $fs->get_contents( $path ) : false;
	}

	/**
	 * Writes a local file.
	 *
	 * @param string $path    Absolute path.
	 * @param string $content Content.
	 * @return bool
	 */
	public static function write_file( $path, $content ) {
		$fs = self::fs();
		return $fs ? (bool) $fs->put_contents( $path, $content, FS_CHMOD_FILE ) : false;
	}

	/* -------------------------------------------------------------------------
	 * Allow uploads + sanitize
	 * ---------------------------------------------------------------------- */

	/**
	 * Adds SVG to the allowed MIME types.
	 *
	 * @param array $mimes MIME types.
	 * @return array
	 */
	public function upload_mimes( $mimes ) {
		if ( self::user_can_upload_svg() ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/**
	 * Makes WordPress accept the real file type of SVG files.
	 *
	 * @param array       $data      File data.
	 * @param string      $file      Full path to the file.
	 * @param string      $filename  File name.
	 * @param array|null  $mimes     Allowed MIME types.
	 * @param string|bool $real_mime Detected MIME type.
	 * @return array
	 */
	public function check_filetype( $data, $file, $filename, $mimes, $real_mime = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( 'svg' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) && self::user_can_upload_svg() ) {
			$data['ext']             = 'svg';
			$data['type']            = 'image/svg+xml';
			$data['proper_filename'] = false;
		}
		return $data;
	}

	/**
	 * Sanitizes SVG files before WordPress moves them into the uploads folder.
	 *
	 * @param array $file Uploaded file data.
	 * @return array
	 */
	public function prefilter( $file ) {
		$name = isset( $file['name'] ) ? $file['name'] : '';
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( 'svgz' === $ext ) {
			$file['error'] = __( 'Compressed (svgz) files cannot be uploaded – please use a plain .svg file.', 'svg-media-optimalizator' );
			return $file;
		}
		if ( 'svg' !== $ext || ! empty( $file['error'] ) ) {
			return $file;
		}
		if ( ! self::user_can_upload_svg() ) {
			$file['error'] = __( 'You are not allowed to upload SVG files.', 'svg-media-optimalizator' );
			return $file;
		}

		$raw = self::read_file( $file['tmp_name'] );
		$svg = false === $raw ? new WP_Error( 'svgmo_file', __( 'The file is not readable or not writable.', 'svg-media-optimalizator' ) ) : SVGMO_Sanitizer::sanitize( $raw );
		if ( ! is_wp_error( $svg ) && ! self::write_file( $file['tmp_name'], $svg ) ) {
			$svg = new WP_Error( 'svgmo_file', __( 'The file is not readable or not writable.', 'svg-media-optimalizator' ) );
		}
		if ( is_wp_error( $svg ) ) {
			/* translators: %s: error message */
			$file['error'] = sprintf( __( 'SVG error: %s', 'svg-media-optimalizator' ), $svg->get_error_message() );
			return $file;
		}

		$file['size'] = strlen( $svg );
		$file['type'] = 'image/svg+xml';
		return $file;
	}

	/**
	 * Runs the automatic actions chosen in the settings after upload.
	 *
	 * @param int $id Attachment ID.
	 */
	public function auto_process( $id ) {
		if ( ! self::is_svg( $id ) ) {
			return;
		}
		$opts    = self::options();
		$actions = array();
		if ( $opts['auto_optimize'] ) {
			$actions[] = 'optimize';
		}
		if ( $opts['auto_currentcolor'] ) {
			$actions[] = 'currentcolor';
		}
		if ( $actions ) {
			$this->process( $id, $actions );
		}
	}

	/* -------------------------------------------------------------------------
	 * Processing (optimize / currentColor / restore)
	 * ---------------------------------------------------------------------- */

	/**
	 * Whether the attachment is an SVG.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function is_svg( $id ) {
		return 'image/svg+xml' === get_post_mime_type( $id );
	}

	/**
	 * Processes an SVG attachment.
	 *
	 * @param int   $id      Attachment ID.
	 * @param array $actions 'optimize', 'currentcolor'.
	 * @param array $args    Option overrides (cc_fill, cc_stroke, precision, remove_title_desc).
	 * @return array|WP_Error
	 */
	public function process( $id, array $actions, array $args = array() ) {
		$path   = get_attached_file( $id );
		$before = $path ? self::read_file( $path ) : false;
		if ( false === $before ) {
			return new WP_Error( 'svgmo_file', __( 'The file is not readable or not writable.', 'svg-media-optimalizator' ) );
		}
		$opts = wp_parse_args( $args, self::options() );
		$svg  = $before;

		foreach ( $actions as $action ) {
			if ( 'optimize' === $action ) {
				$svg = SVGMO_Processor::optimize(
					$svg,
					array(
						'precision'         => (int) $opts['precision'],
						'remove_title_desc' => (bool) $opts['remove_title_desc'],
					)
				);
			} elseif ( 'currentcolor' === $action ) {
				$svg = SVGMO_Processor::to_current_color(
					$svg,
					array(
						'fill'   => (bool) $opts['cc_fill'],
						'stroke' => (bool) $opts['cc_stroke'],
					)
				);
			}
			if ( is_wp_error( $svg ) ) {
				return $svg;
			}
		}

		// Back up the original before the first change (for restoring).
		if ( $svg !== $before && '' === (string) get_post_meta( $id, self::META_BACKUP, true ) ) {
			update_post_meta( $id, self::META_BACKUP, wp_slash( $before ) );
		}

		if ( ! $this->write( $id, $path, $svg ) ) {
			return new WP_Error( 'svgmo_file', __( 'The file is not writable.', 'svg-media-optimalizator' ) );
		}

		return array(
			'before' => strlen( $before ),
			'after'  => strlen( $svg ),
		);
	}

	/**
	 * Restores the original SVG.
	 *
	 * @param int $id Attachment ID.
	 * @return true|WP_Error
	 */
	public function restore( $id ) {
		$orig = (string) get_post_meta( $id, self::META_BACKUP, true );
		if ( '' === $orig ) {
			return new WP_Error( 'svgmo_nobackup', __( 'No saved original version.', 'svg-media-optimalizator' ) );
		}
		// The backup is re-sanitized before it is written back.
		$orig = SVGMO_Sanitizer::sanitize( $orig );
		if ( is_wp_error( $orig ) ) {
			return $orig;
		}
		if ( ! $this->write( $id, get_attached_file( $id ), $orig ) ) {
			return new WP_Error( 'svgmo_file', __( 'The file is not writable.', 'svg-media-optimalizator' ) );
		}
		delete_post_meta( $id, self::META_BACKUP );
		return true;
	}

	/**
	 * Writes the file and refreshes metadata and caches.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $path File path.
	 * @param string $svg  SVG content.
	 * @return bool
	 */
	private function write( $id, $path, $svg ) {
		if ( ! $path || ! self::write_file( $path, $svg ) ) {
			return false;
		}
		clearstatcache( true, $path );

		$meta = wp_get_attachment_metadata( $id );
		$meta = $this->svg_metadata( is_array( $meta ) ? $meta : array(), $id, $svg );
		wp_update_attachment_metadata( $id, $meta );

		// Elementor caches inline SVG content – clear it.
		delete_post_meta( $id, '_elementor_inline_svg' );

		do_action( 'svgmo_file_updated', $id, $path );
		return true;
	}

	/* -------------------------------------------------------------------------
	 * Metadata, Media Library display
	 * ---------------------------------------------------------------------- */

	/**
	 * Builds attachment metadata for an SVG.
	 *
	 * @param array       $meta Existing metadata.
	 * @param int         $id   Attachment ID.
	 * @param string|null $svg  SVG content (read from disk when null).
	 * @return array
	 */
	private function svg_metadata( array $meta, $id, $svg = null ) {
		$path = get_attached_file( $id );
		if ( null === $svg ) {
			$svg = self::read_file( $path );
		}
		$info             = SVGMO_Processor::analyze( (string) $svg );
		$meta['width']    = $info['width'];
		$meta['height']   = $info['height'];
		$meta['file']     = _wp_relative_upload_path( $path );
		$meta['filesize'] = strlen( (string) $svg );
		$meta['sizes']    = array();
		return $meta;
	}

	/**
	 * Filter: attachment metadata.
	 *
	 * @param array $meta Metadata.
	 * @param int   $id   Attachment ID.
	 * @return array
	 */
	public function generate_metadata( $meta, $id ) {
		if ( self::is_svg( $id ) ) {
			$meta = $this->svg_metadata( is_array( $meta ) ? $meta : array(), $id );
		}
		return $meta;
	}

	/**
	 * Filter: Media Library JS data – adds sizes so SVGs get real previews.
	 *
	 * @param array   $response   Attachment data.
	 * @param WP_Post $attachment Attachment.
	 * @return array
	 */
	public function prepare_for_js( $response, $attachment ) {
		if ( 'image/svg+xml' !== $response['mime'] ) {
			return $response;
		}
		$path = get_attached_file( $attachment->ID );
		$ver  = $path && file_exists( $path ) ? filemtime( $path ) : SVGMO_VERSION;
		$url  = add_query_arg( 'v', $ver, $response['url'] );
		$meta = wp_get_attachment_metadata( $attachment->ID );
		$w    = ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
		$h    = ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;

		$response['image']  = array(
			'src'    => $url,
			'width'  => $w,
			'height' => $h,
		);
		$response['icon']   = $url;
		$response['width']  = $w;
		$response['height'] = $h;

		$size              = array(
			'url'         => $url,
			'width'       => $w,
			'height'      => $h,
			'orientation' => $h > $w ? 'portrait' : 'landscape',
		);
		$response['sizes'] = array(
			'full'      => $size,
			'medium'    => $size,
			'thumbnail' => $size,
		);
		return $response;
	}

	/**
	 * Filter: fills in missing SVG dimensions.
	 *
	 * @param array|false  $image Image data.
	 * @param int          $id    Attachment ID.
	 * @param string|int[] $size  Requested size.
	 * @param bool         $icon  Whether an icon was requested.
	 * @return array|false
	 */
	public function image_src( $image, $id, $size, $icon ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $image && self::is_svg( $id ) && ( empty( $image[1] ) || $image[1] <= 1 ) ) {
			$meta = wp_get_attachment_metadata( $id );
			if ( empty( $meta['width'] ) ) {
				$meta = $this->svg_metadata( is_array( $meta ) ? $meta : array(), $id );
			}
			$image[1] = (int) $meta['width'];
			$image[2] = (int) $meta['height'];
		}
		return $image;
	}

	/**
	 * Filter: no srcset for SVGs.
	 *
	 * @param array  $sources    Sources.
	 * @param array  $size_array Size.
	 * @param string $src        Image URL.
	 * @param array  $meta       Metadata.
	 * @param int    $id         Attachment ID.
	 * @return array|false
	 */
	public function no_srcset( $sources, $size_array, $src, $meta, $id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		return self::is_svg( $id ) ? false : $sources;
	}
}

SVG_Media_Optimalizator::instance();
