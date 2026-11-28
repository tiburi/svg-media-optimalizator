<?php
/**
 * Admin UI: settings, Media Library panel, AJAX.
 *
 * @package SVG_Media_Optimalizator
 */

defined( 'ABSPATH' ) || exit;

class SVGMO_Admin {

	const TD = 'svg-media-optimalizator';

	/** @var SVG_Media_Optimalizator */
	private $plugin;

	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SVGMO_FILE ), array( $this, 'action_links' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'fields' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		// Wherever the media modal is loaded (post editor, Elementor editor, ...).
		add_action( 'wp_enqueue_media', array( $this, 'assets' ) );
		add_action( 'wp_ajax_svgmo_action', array( $this, 'ajax' ) );
		add_action( 'admin_notices', array( $this, 'conflict_notice' ) );
	}

	/* ---------------------------------------------------------------------- */

	public function menu() {
		add_options_page(
			__( 'SVG Media & Optimizer', 'svg-media-optimalizator' ),
			__( 'SVG Media', 'svg-media-optimalizator' ),
			'manage_options',
			'svgmo',
			array( $this, 'settings_page' )
		);
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=svgmo' ) ) . '">' . esc_html__( 'Settings', 'svg-media-optimalizator' ) . '</a>' );
		return $links;
	}

	public function register_settings() {
		register_setting(
			'svgmo',
			SVG_Media_Optimalizator::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => SVG_Media_Optimalizator::defaults(),
			)
		);
	}

	public function sanitize_options( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		foreach ( SVG_Media_Optimalizator::defaults() as $key => $def ) {
			if ( 'precision' === $key ) {
				$out[ $key ] = isset( $in[ $key ] ) ? max( 0, min( 6, (int) $in[ $key ] ) ) : $def;
			} else {
				$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
			}
		}
		return $out;
	}

	public function settings_page() {
		$o  = SVG_Media_Optimalizator::options();
		$n  = SVG_Media_Optimalizator::OPTION;
		$cb = function ( $key, $label, $help = '' ) use ( $o, $n ) {
			printf(
				'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>%5$s<br>',
				esc_attr( $n ),
				esc_attr( $key ),
				checked( 1, (int) $o[ $key ], false ),
				esc_html( $label ),
				$help ? '<p class="description" style="margin:2px 0 10px 24px">' . esc_html( $help ) . '</p>' : ''
			);
		};
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SVG Media & Optimizer', 'svg-media-optimalizator' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'svgmo' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Upload permission', 'svg-media-optimalizator' ); ?></th>
						<td>
							<?php
							$cb(
								'admins_only',
								__( 'Only administrators can upload SVG files', 'svg-media-optimalizator' ),
								__( 'When off, anyone who can upload media can upload SVGs. Every SVG is sanitized for security.', 'svg-media-optimalizator' )
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Automatic processing on upload', 'svg-media-optimalizator' ); ?></th>
						<td>
							<?php
							$cb( 'auto_optimize', __( 'Compress every uploaded SVG', 'svg-media-optimalizator' ) );
							$cb(
								'auto_currentcolor',
								__( 'Convert colors → currentColor on every upload', 'svg-media-optimalizator' ),
								__( 'Only turn this on if you upload almost exclusively single-color icons. Otherwise you can do it per file in the Media Library.', 'svg-media-optimalizator' )
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'currentColor defaults', 'svg-media-optimalizator' ); ?></th>
						<td>
							<?php
							$cb( 'cc_fill', __( 'Replace fill colors', 'svg-media-optimalizator' ) );
							$cb( 'cc_stroke', __( 'Replace stroke colors', 'svg-media-optimalizator' ) );
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svgmo-precision"><?php esc_html_e( 'Compression precision', 'svg-media-optimalizator' ); ?></label></th>
						<td>
							<input id="svgmo-precision" type="number" min="0" max="6" name="<?php echo esc_attr( $n ); ?>[precision]" value="<?php echo esc_attr( $o['precision'] ); ?>" class="small-text">
							<?php esc_html_e( 'decimal places', 'svg-media-optimalizator' ); ?>
							<p class="description"><?php esc_html_e( '3 works for most icons. If an SVG with a very small viewBox gets distorted, raise it to 4–5.', 'svg-media-optimalizator' ); ?></p>
							<br>
							<?php
							$cb(
								'remove_title_desc',
								__( 'Remove <title> and <desc> elements', 'svg-media-optimalizator' ),
								__( 'Smaller file, but screen readers may use these.', 'svg-media-optimalizator' )
							);
							?>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p><?php echo wp_kses( __( 'Open an SVG in the <strong>Media Library</strong> (or look at the attachment details right after uploading) to compress it, convert its colors to currentColor, or restore the original.', 'svg-media-optimalizator' ), array( 'strong' => array() ) ); ?></p>
		</div>
		<?php
	}

	public function conflict_notice() {
		if ( ! current_user_can( 'activate_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			return;
		}
		if ( is_plugin_active( 'easy-svg/easy-svg.php' ) ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%1$s:</strong> %2$s</p></div>',
				esc_html__( 'SVG Media & Optimizer', 'svg-media-optimalizator' ),
				esc_html__( 'The Easy SVG Support plugin is still active. Deactivate it so the two do not conflict.', 'svg-media-optimalizator' )
			);
		}
	}

	/* ---------------------------------------------------------------------- */

	/**
	 * Loads assets on the Media Library and attachment edit screens.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function admin_assets( $hook_suffix ) {
		if ( in_array( $hook_suffix, array( 'upload.php', 'post.php', 'post-new.php', 'media-new.php' ), true ) ) {
			$this->assets();
		}
	}

	/**
	 * Enqueues the panel script and styles.
	 */
	public function assets() {
		wp_enqueue_style( 'svgmo-admin', SVGMO_URL . 'assets/admin.css', array(), SVGMO_VERSION );
		wp_enqueue_script( 'svgmo-admin', SVGMO_URL . 'assets/admin.js', array( 'jquery' ), SVGMO_VERSION, true );
		wp_localize_script(
			'svgmo-admin',
			'SVGMO',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'svgmo' ),
				'i18n'  => array(
					'confirmRestore' => __( 'Are you sure you want to restore the original SVG?', 'svg-media-optimalizator' ),
					'error'          => __( 'An error occurred.', 'svg-media-optimalizator' ),
				),
			)
		);
	}

	public function fields( $fields, $post ) {
		if ( SVG_Media_Optimalizator::is_svg( $post->ID ) && current_user_can( 'edit_post', $post->ID ) ) {
			$fields['svgmo'] = array(
				'label' => __( 'SVG tools', 'svg-media-optimalizator' ),
				'input' => 'html',
				'html'  => $this->panel( $post->ID ),
			);
		}
		return $fields;
	}

	/**
	 * Panel HTML (also returned after AJAX actions).
	 */
	public function panel( $id, $message = '', $is_error = false ) {
		$o      = SVG_Media_Optimalizator::options();
		$path   = get_attached_file( $id );
		$svg    = (string) SVG_Media_Optimalizator::read_file( $path );
		$size   = strlen( $svg );
		$info   = SVGMO_Processor::analyze( $svg );
		$backup = (string) get_post_meta( $id, SVG_Media_Optimalizator::META_BACKUP, true );
		$url    = add_query_arg( 'v', $path && file_exists( $path ) ? filemtime( $path ) : time(), wp_get_attachment_url( $id ) );

		ob_start();
		?>
		<div class="svgmo-panel" data-id="<?php echo (int) $id; ?>">
			<div class="svgmo-preview">
				<img src="<?php echo esc_url( $url ); ?>" alt="">
				<img src="<?php echo esc_url( $url ); ?>" alt="" class="svgmo-dark">
			</div>
			<p class="svgmo-stats">
				<strong><?php echo esc_html( size_format( $size, 1 ) ); ?></strong>
				<?php if ( $backup ) : ?>
					<?php
					printf(
						/* translators: 1: original file size, 2: percentage saved */
						esc_html__( '(original: %1$s, −%2$s%%)', 'svg-media-optimalizator' ),
						esc_html( size_format( strlen( $backup ), 1 ) ),
						esc_html( max( 0, round( ( 1 - $size / max( 1, strlen( $backup ) ) ) * 100 ) ) )
					);
					?>
				<?php endif; ?>
				<?php if ( $info['width'] ) : ?>
					· <?php echo (int) $info['width']; ?>×<?php echo (int) $info['height']; ?>
				<?php endif; ?>
			</p>
			<p class="svgmo-colors">
				<?php if ( $info['colors'] ) : ?>
					<?php
					printf(
						/* translators: %d: number of colors */
						esc_html__( 'Colors (%d):', 'svg-media-optimalizator' ),
						count( $info['colors'] )
					);
					foreach ( array_slice( $info['colors'], 0, 12 ) as $c ) {
						printf( ' <span class="svgmo-swatch" title="%1$s" style="background:%1$s"></span>', esc_attr( $c ) );
					}
					?>
				<?php else : ?>
					<span class="svgmo-ok">✓ <?php esc_html_e( 'No fixed colors – can be recolored from Elementor', 'svg-media-optimalizator' ); ?></span>
				<?php endif; ?>
			</p>
			<?php if ( count( $info['colors'] ) > 1 || $info['has_gradient'] ) : ?>
				<p class="svgmo-warn">
					<?php
					echo esc_html(
						$info['has_gradient']
							? __( 'Multi-color / gradient SVG – it will become single-color after currentColor.', 'svg-media-optimalizator' )
							: __( 'Multi-color SVG – it will become single-color after currentColor.', 'svg-media-optimalizator' )
					);
					?>
				</p>
			<?php endif; ?>

			<div class="svgmo-actions">
				<button type="button" class="button button-primary" data-svgmo="optimize"><?php esc_html_e( 'Compress SVG', 'svg-media-optimalizator' ); ?></button>
				<button type="button" class="button" data-svgmo="currentcolor"><?php esc_html_e( 'Colors → currentColor', 'svg-media-optimalizator' ); ?></button>
			</div>
			<div class="svgmo-cc-opts">
				<label><input type="checkbox" class="svgmo-fill" <?php checked( $o['cc_fill'] ); ?>> fill</label>
				<label><input type="checkbox" class="svgmo-stroke" <?php checked( $o['cc_stroke'] ); ?>> stroke</label>
			</div>
			<?php if ( $backup ) : ?>
				<p><button type="button" class="button-link svgmo-restore" data-svgmo="restore">↺ <?php esc_html_e( 'Restore original', 'svg-media-optimalizator' ); ?></button></p>
			<?php endif; ?>
			<?php if ( $message ) : ?>
				<p class="svgmo-msg <?php echo $is_error ? 'is-error' : 'is-ok'; ?>"><?php echo esc_html( $message ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public function ajax() {
		check_ajax_referer( 'svgmo', 'nonce' );

		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$action = isset( $_POST['svgmo'] ) ? sanitize_key( wp_unslash( $_POST['svgmo'] ) ) : '';

		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! SVG_Media_Optimalizator::is_svg( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied, or the file is not an SVG.', 'svg-media-optimalizator' ) ), 403 );
		}

		$fill   = isset( $_POST['fill'] ) ? sanitize_key( wp_unslash( $_POST['fill'] ) ) : '';
		$stroke = isset( $_POST['stroke'] ) ? sanitize_key( wp_unslash( $_POST['stroke'] ) ) : '';
		$args   = array(
			'cc_fill'   => 'true' === $fill,
			'cc_stroke' => 'true' === $stroke,
		);

		switch ( $action ) {
			case 'optimize':
				$res = $this->plugin->process( $id, array( 'optimize' ) );
				$msg = is_wp_error( $res ) ? $res->get_error_message()
					: sprintf(
						/* translators: 1: size before, 2: size after */
						__( 'Compressed: %1$s → %2$s', 'svg-media-optimalizator' ),
						size_format( $res['before'], 1 ),
						size_format( $res['after'], 1 )
					);
				break;
			case 'currentcolor':
				if ( ! $args['cc_fill'] && ! $args['cc_stroke'] ) {
					$res = new WP_Error( 'svgmo', __( 'Tick fill and/or stroke.', 'svg-media-optimalizator' ) );
				} else {
					$res = $this->plugin->process( $id, array( 'currentcolor' ), $args );
				}
				$msg = is_wp_error( $res ) ? $res->get_error_message() : __( 'Colors converted to currentColor.', 'svg-media-optimalizator' );
				break;
			case 'restore':
				$res = $this->plugin->restore( $id );
				$msg = is_wp_error( $res ) ? $res->get_error_message() : __( 'Original SVG restored.', 'svg-media-optimalizator' );
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Unknown action.', 'svg-media-optimalizator' ) ), 400 );
		}

		$err  = is_wp_error( $res );
		$path = get_attached_file( $id );
		wp_send_json(
			array(
				'success' => ! $err,
				'data'    => array(
					'html' => $this->panel( $id, $msg, $err ),
					'url'  => add_query_arg( 'v', $path && file_exists( $path ) ? filemtime( $path ) . wp_rand( 1, 999 ) : time(), wp_get_attachment_url( $id ) ),
				),
			)
		);
	}
}
