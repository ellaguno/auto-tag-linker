<?php
/**
 * Plugin Name: Auto Tag Linker
 * Plugin URI: https://sesolibre.com/2024/10/24/plugin-wordpress-auto-tag-linker/
 * Description: Automatically links words in your posts to their tag archives or to the URLs you choose.
 * Version: 1.5.1
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Author: Eduardo Llaguno
 * Author URI: https://sesolibre.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: auto-tag-linker
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AUTO_TAG_LINKER_VERSION', '1.5.1' );

/**
 * Main plugin class.
 */
class AutoTagLinker {

	const OPTION     = 'auto_tag_linker_settings';
	const GROUP      = 'auto_tag_linker_options';
	const TAGS_CACHE = 'auto_tag_linker_tags';
	const META_OFF   = '_disable_auto_linking';

	/**
	 * Elements whose text is never linked.
	 *
	 * @var string[]
	 */
	private static $skip_elements = array(
		'a', 'script', 'style', 'code', 'pre', 'textarea', 'button', 'select', 'option',
		'iframe', 'svg', 'math', 'noscript', 'kbd', 'samp', 'var', 'object', 'video', 'audio',
	);

	/**
	 * Placeholders for links/entities created while processing one text node.
	 *
	 * @var string[]
	 */
	private $placeholders = array();

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'max_links_per_tag'   => 1,
			'open_new_window'     => false,
			'enable_tags'         => true,
			'enable_custom_words' => true,
			'enabled_post_types'  => array( 'post' ),
			'custom_words'        => '',
			'blacklist'           => '',
			'link_underline'      => 'hover',
			'link_color'          => 'inherit',
			'link_custom_color'   => '#0073aa',
			'link_bold'           => false,
		);
	}

	public function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Keep the tag cache in sync with the tag list.
		add_action( 'created_post_tag', array( __CLASS__, 'flush_tag_cache' ) );
		add_action( 'edited_post_tag', array( __CLASS__, 'flush_tag_cache' ) );
		add_action( 'delete_post_tag', array( __CLASS__, 'flush_tag_cache' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
			add_action( 'save_post', array( $this, 'save_meta_box_data' ) );
		} else {
			add_filter( 'the_content', array( $this, 'process_content' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_link_style' ) );
		}
	}

	public function load_textdomain() {
		// Loads the Spanish translation bundled in /languages; WordPress only
		// auto-loads language packs installed from translate.wordpress.org.
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		load_plugin_textdomain( 'auto-tag-linker', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}

	public function add_admin_menu() {
		add_options_page(
			__( 'Auto Tag Linker Settings', 'auto-tag-linker' ),
			__( 'Auto Tag Linker', 'auto-tag-linker' ),
			'manage_options',
			'auto-tag-linker',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);

		// Versions before 1.5.1 stored free-form CSS; drop it.
		$stored = get_option( self::OPTION );
		if ( is_array( $stored ) && array_key_exists( 'custom_css', $stored ) ) {
			unset( $stored['custom_css'] );
			update_option( self::OPTION, $stored );
		}
	}

	/**
	 * Sanitize the settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();

		$out['max_links_per_tag']   = min( 10, max( 1, absint( isset( $input['max_links_per_tag'] ) ? $input['max_links_per_tag'] : 1 ) ) );
		$out['open_new_window']     = ! empty( $input['open_new_window'] );
		$out['enable_tags']         = ! empty( $input['enable_tags'] );
		$out['enable_custom_words'] = ! empty( $input['enable_custom_words'] );

		$public_types              = get_post_types( array( 'public' => true ), 'names' );
		$types                     = isset( $input['enabled_post_types'] ) ? (array) $input['enabled_post_types'] : array();
		$out['enabled_post_types'] = array_values( array_intersect( array_map( 'sanitize_key', $types ), $public_types ) );

		// Custom words: one "word|URL" per line (URL optional).
		$lines = array();
		$raw   = isset( $input['custom_words'] ) ? (string) $input['custom_words'] : '';
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$word  = sanitize_text_field( $parts[0] );
			if ( '' === $word ) {
				continue;
			}
			$url     = isset( $parts[1] ) ? esc_url_raw( $parts[1] ) : '';
			$lines[] = '' !== $url ? $word . '|' . $url : $word;
		}
		$out['custom_words'] = implode( "\n", $lines );

		$out['blacklist']  = isset( $input['blacklist'] ) ? sanitize_textarea_field( $input['blacklist'] ) : '';

		// Link appearance: fixed choices only, the CSS is generated by the plugin.
		$underline             = isset( $input['link_underline'] ) ? sanitize_key( $input['link_underline'] ) : '';
		$out['link_underline'] = in_array( $underline, array( 'hover', 'always', 'none' ), true ) ? $underline : 'hover';
		$color                 = isset( $input['link_color'] ) ? sanitize_key( $input['link_color'] ) : '';
		$out['link_color']     = in_array( $color, array( 'inherit', 'theme', 'custom' ), true ) ? $color : 'inherit';
		$hex                   = isset( $input['link_custom_color'] ) ? sanitize_hex_color( $input['link_custom_color'] ) : '';
		$out['link_custom_color'] = $hex ? $hex : '#0073aa';
		$out['link_bold']      = ! empty( $input['link_bold'] );

		self::flush_tag_cache();

		return $out;
	}

	/**
	 * Get a setting, falling back to its default.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public function get_option( $key ) {
		$options  = get_option( self::OPTION );
		$defaults = self::defaults();
		$options  = is_array( $options ) ? array_merge( $defaults, $options ) : $defaults;
		return $options[ $key ];
	}

	public static function flush_tag_cache() {
		delete_transient( self::TAGS_CACHE );
	}

	/**
	 * the_content filter.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function process_content( $content ) {
		if ( ! is_main_query() || ! is_singular() || '' === trim( (string) $content ) ) {
			return $content;
		}

		$post = get_post();
		if ( ! $post || get_post_meta( $post->ID, self::META_OFF, true ) ) {
			return $content;
		}

		if ( ! in_array( $post->post_type, (array) $this->get_option( 'enabled_post_types' ), true ) ) {
			return $content;
		}

		return $this->link_content( $content );
	}

	/**
	 * Add links to an HTML fragment.
	 *
	 * Each term is linked at most "max_links_per_tag" times in the whole
	 * fragment. Text inside links, scripts, code blocks and similar elements is
	 * left untouched, and generated links are never matched again.
	 *
	 * @param string $content HTML.
	 * @return string
	 */
	public function link_content( $content ) {
		$terms = $this->get_candidate_terms( $content );
		if ( empty( $terms ) ) {
			return $content;
		}

		$tokens = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $tokens ) ) {
			return $content;
		}

		$max        = (int) $this->get_option( 'max_links_per_tag' );
		$new_window = (bool) $this->get_option( 'open_new_window' );
		$counts     = array();
		$skip_stack = array();

		foreach ( $tokens as $i => $token ) {
			if ( '<' === $token[0] ) {
				if ( preg_match( '#^<(/?)([a-zA-Z][a-zA-Z0-9-]*)#', $token, $m ) ) {
					$name = strtolower( $m[2] );
					if ( in_array( $name, self::$skip_elements, true ) ) {
						if ( '/' === $m[1] ) {
							$pos = array_search( $name, array_reverse( $skip_stack, true ), true );
							if ( false !== $pos ) {
								$skip_stack = array_slice( $skip_stack, 0, $pos );
							}
						} elseif ( '/>' !== substr( rtrim( $token ), -2 ) ) {
							$skip_stack[] = $name;
						}
					}
				}
				continue;
			}

			if ( ! empty( $skip_stack ) ) {
				continue;
			}

			$tokens[ $i ] = $this->link_text( $token, $terms, $counts, $max, $new_window );
		}

		return implode( '', $tokens );
	}

	/**
	 * Link terms inside one text node.
	 *
	 * @param string $text       Text (no tags).
	 * @param array  $terms      Candidate terms.
	 * @param array  $counts     Links made so far per term (by reference).
	 * @param int    $max        Max links per term.
	 * @param bool   $new_window Open in a new window.
	 * @return string
	 */
	private function link_text( $text, $terms, &$counts, $max, $new_window ) {
		$this->placeholders = array();

		// Protect HTML entities so a term can never match inside one.
		$text = preg_replace_callback(
			'/&#?[a-zA-Z0-9]+;/',
			function ( $m ) {
				return $this->hold( $m[0] );
			},
			$text
		);

		foreach ( $terms as $term ) {
			$key  = $term['key'];
			$left = $max - ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 );
			if ( $left <= 0 ) {
				continue;
			}

			$pattern = '/(?<![\p{L}\p{N}_])' . preg_quote( $term['text'], '/' ) . '(?![\p{L}\p{N}_])/u';
			$made    = 0;
			$result  = preg_replace_callback(
				$pattern,
				function ( $m ) use ( $term, $new_window, &$made ) {
					++$made;
					$target = $new_window ? ' target="_blank" rel="noopener noreferrer"' : '';
					return $this->hold(
						sprintf(
							'<a href="%s"%s class="auto-tag-link">%s</a>',
							esc_url( $term['url'] ),
							$target,
							esc_html( $m[0] )
						)
					);
				},
				$text,
				$left
			);

			if ( null !== $result ) {
				$text = $result;
			}
			if ( $made > 0 ) {
				$counts[ $key ] = ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 ) + $made;
			}
		}

		return strtr( $text, $this->placeholders );
	}

	/**
	 * Store a fragment and return a placeholder made only of private-use
	 * characters, which no term can match.
	 *
	 * @param string $html Fragment.
	 * @return string Placeholder.
	 */
	private function hold( $html ) {
		static $digits = array( "\u{E010}", "\u{E011}", "\u{E012}", "\u{E013}", "\u{E014}", "\u{E015}", "\u{E016}", "\u{E017}", "\u{E018}", "\u{E019}" );

		$index = count( $this->placeholders );
		$key   = "\u{E000}";
		foreach ( str_split( (string) $index ) as $digit ) {
			$key .= $digits[ (int) $digit ];
		}
		$key .= "\u{E001}";

		$this->placeholders[ $key ] = $html;
		return $key;
	}

	/**
	 * Terms (custom words first, then tags) that actually appear in the content.
	 *
	 * @param string $content HTML.
	 * @return array List of [text, url, key].
	 */
	private function get_candidate_terms( $content ) {
		$plain = wp_strip_all_tags( $content );
		if ( '' === $plain ) {
			return array();
		}

		$blacklist = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $this->get_option( 'blacklist' ) ) as $word ) {
			$word = trim( $word );
			if ( '' !== $word ) {
				$blacklist[ mb_strtolower( $word ) ] = true;
			}
		}

		$terms = array();
		$seen  = array();

		if ( $this->get_option( 'enable_custom_words' ) ) {
			foreach ( preg_split( '/\r\n|\r|\n/', (string) $this->get_option( 'custom_words' ) ) as $line ) {
				$parts = array_map( 'trim', explode( '|', $line, 2 ) );
				$word  = $parts[0];
				$key   = mb_strtolower( $word );
				if ( '' === $word || isset( $blacklist[ $key ] ) || isset( $seen[ $key ] ) || false === strpos( $plain, $word ) ) {
					continue;
				}
				$url          = ! empty( $parts[1] ) ? $parts[1] : add_query_arg( 's', rawurlencode( $word ), home_url( '/' ) );
				$terms[]      = array( 'text' => $word, 'url' => $url, 'key' => $key );
				$seen[ $key ] = true;
			}
		}

		if ( $this->get_option( 'enable_tags' ) ) {
			$tags = array();
			foreach ( self::get_all_tags() as $term_id => $name ) {
				$key = mb_strtolower( $name );
				if ( '' === $name || isset( $blacklist[ $key ] ) || isset( $seen[ $key ] ) || false === strpos( $plain, $name ) ) {
					continue;
				}
				$link = get_tag_link( $term_id );
				if ( ! $link || is_wp_error( $link ) ) {
					continue;
				}
				$tags[]       = array( 'text' => $name, 'url' => $link, 'key' => $key );
				$seen[ $key ] = true;
			}

			// Longer tags first, so "Artificial Intelligence" wins over "Intelligence".
			usort(
				$tags,
				function ( $a, $b ) {
					return mb_strlen( $b['text'] ) - mb_strlen( $a['text'] );
				}
			);
			$terms = array_merge( $terms, $tags );
		}

		return $terms;
	}

	/**
	 * All tag names keyed by term ID (cached).
	 *
	 * @return array
	 */
	private static function get_all_tags() {
		$tags = get_transient( self::TAGS_CACHE );
		if ( is_array( $tags ) ) {
			return $tags;
		}

		$tags  = array();
		$terms = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$tags[ $term->term_id ] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
			}
		}

		set_transient( self::TAGS_CACHE, $tags, DAY_IN_SECONDS );
		return $tags;
	}

	/**
	 * Styles for the generated links, built from the appearance settings.
	 * Only the plugin's own .auto-tag-link class is targeted.
	 */
	public function enqueue_link_style() {
		if ( ! is_singular() ) {
			return;
		}

		$rules = array();
		$hover = array();

		switch ( $this->get_option( 'link_underline' ) ) {
			case 'always':
				$rules[] = 'text-decoration: underline !important';
				break;
			case 'none':
				$rules[] = 'text-decoration: none !important';
				$hover[] = 'text-decoration: none !important';
				break;
			default:
				$rules[] = 'text-decoration: none !important';
				$hover[] = 'text-decoration: underline !important';
		}

		$color = $this->get_option( 'link_color' );
		if ( 'inherit' === $color ) {
			$rules[] = 'color: inherit';
		} elseif ( 'custom' === $color ) {
			$hex = sanitize_hex_color( $this->get_option( 'link_custom_color' ) );
			if ( $hex ) {
				$rules[] = 'color: ' . $hex;
			}
		}

		if ( $this->get_option( 'link_bold' ) ) {
			$rules[] = 'font-weight: bold';
		}

		$css = 'a.auto-tag-link { ' . implode( '; ', $rules ) . '; }';
		if ( $hover ) {
			$css .= ' a.auto-tag-link:hover, a.auto-tag-link:focus { ' . implode( '; ', $hover ) . '; }';
		}

		wp_register_style( 'auto-tag-linker', false, array(), AUTO_TAG_LINKER_VERSION );
		wp_enqueue_style( 'auto-tag-linker' );
		wp_add_inline_style( 'auto-tag-linker', $css );
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'auto-tag-linker' ) );
		}
		$name = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th colspan="2">
							<h2 class="title"><?php esc_html_e( 'General Settings', 'auto-tag-linker' ); ?></h2>
						</th>
					</tr>

					<tr>
						<th scope="row">
							<label for="max_links_per_tag"><?php esc_html_e( 'Maximum links per word/tag', 'auto-tag-linker' ); ?></label>
						</th>
						<td>
							<input type="number" id="max_links_per_tag"
								name="<?php echo esc_attr( $name ); ?>[max_links_per_tag]"
								value="<?php echo esc_attr( $this->get_option( 'max_links_per_tag' ) ); ?>"
								min="1" max="10">
							<p class="description"><?php esc_html_e( 'How many times the same word or tag is linked in each post.', 'auto-tag-linker' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Open links in new window', 'auto-tag-linker' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[open_new_window]" value="1" <?php checked( $this->get_option( 'open_new_window' ) ); ?>>
								<?php esc_html_e( 'Open in new window', 'auto-tag-linker' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Link Sources', 'auto-tag-linker' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enable_tags]" value="1" <?php checked( $this->get_option( 'enable_tags' ) ); ?>>
								<?php esc_html_e( 'Enable tag linking', 'auto-tag-linker' ); ?>
							</label>
							<br>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enable_custom_words]" value="1" <?php checked( $this->get_option( 'enable_custom_words' ) ); ?>>
								<?php esc_html_e( 'Enable custom word linking', 'auto-tag-linker' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Post Types', 'auto-tag-linker' ); ?></th>
						<td>
							<?php
							$enabled_types = (array) $this->get_option( 'enabled_post_types' );
							foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $post_type ) :
								?>
								<label style="display: block; margin-bottom: 5px;">
									<input type="checkbox"
										name="<?php echo esc_attr( $name ); ?>[enabled_post_types][]"
										value="<?php echo esc_attr( $post_type->name ); ?>"
										<?php checked( in_array( $post_type->name, $enabled_types, true ) ); ?>>
									<?php echo esc_html( $post_type->label ); ?>
								</label>
							<?php endforeach; ?>
							<p class="description">
								<?php esc_html_e( 'Select which post types should have auto-linking enabled.', 'auto-tag-linker' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="custom_words"><?php esc_html_e( 'Custom Words', 'auto-tag-linker' ); ?></label>
						</th>
						<td>
							<textarea id="custom_words" name="<?php echo esc_attr( $name ); ?>[custom_words]" rows="10" class="large-text code"><?php echo esc_textarea( $this->get_option( 'custom_words' ) ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'One word per line. Format: word|URL (URL is optional)', 'auto-tag-linker' ); ?><br>
								<?php esc_html_e( 'Example:', 'auto-tag-linker' ); ?><br>
								<code>WordPress|https://wordpress.org</code><br><code>PHP</code>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="blacklist"><?php esc_html_e( 'Blacklist', 'auto-tag-linker' ); ?></label>
						</th>
						<td>
							<textarea id="blacklist" name="<?php echo esc_attr( $name ); ?>[blacklist]" rows="5" class="large-text code"><?php echo esc_textarea( $this->get_option( 'blacklist' ) ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Words to exclude from linking. One per line.', 'auto-tag-linker' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Link appearance', 'auto-tag-linker' ); ?></th>
						<td>
							<fieldset>
								<p>
									<label for="link_underline"><?php esc_html_e( 'Underline', 'auto-tag-linker' ); ?></label>
									<select id="link_underline" name="<?php echo esc_attr( $name ); ?>[link_underline]">
										<option value="hover" <?php selected( $this->get_option( 'link_underline' ), 'hover' ); ?>><?php esc_html_e( 'Only on hover', 'auto-tag-linker' ); ?></option>
										<option value="always" <?php selected( $this->get_option( 'link_underline' ), 'always' ); ?>><?php esc_html_e( 'Always', 'auto-tag-linker' ); ?></option>
										<option value="none" <?php selected( $this->get_option( 'link_underline' ), 'none' ); ?>><?php esc_html_e( 'Never', 'auto-tag-linker' ); ?></option>
									</select>
								</p>
								<p>
									<label for="link_color"><?php esc_html_e( 'Color', 'auto-tag-linker' ); ?></label>
									<select id="link_color" name="<?php echo esc_attr( $name ); ?>[link_color]">
										<option value="inherit" <?php selected( $this->get_option( 'link_color' ), 'inherit' ); ?>><?php esc_html_e( 'Same as the surrounding text', 'auto-tag-linker' ); ?></option>
										<option value="theme" <?php selected( $this->get_option( 'link_color' ), 'theme' ); ?>><?php esc_html_e( 'Theme link color', 'auto-tag-linker' ); ?></option>
										<option value="custom" <?php selected( $this->get_option( 'link_color' ), 'custom' ); ?>><?php esc_html_e( 'Custom color', 'auto-tag-linker' ); ?></option>
									</select>
									<input type="color" id="link_custom_color" name="<?php echo esc_attr( $name ); ?>[link_custom_color]" value="<?php echo esc_attr( $this->get_option( 'link_custom_color' ) ); ?>" aria-label="<?php esc_attr_e( 'Custom color', 'auto-tag-linker' ); ?>">
								</p>
								<p>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[link_bold]" value="1" <?php checked( $this->get_option( 'link_bold' ) ); ?>>
										<?php esc_html_e( 'Bold', 'auto-tag-linker' ); ?>
									</label>
								</p>
								<p class="description">
									<?php esc_html_e( 'The custom color is used only when "Custom color" is selected.', 'auto-tag-linker' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
				</table>

				<?php submit_button( esc_html__( 'Save Changes', 'auto-tag-linker' ) ); ?>
			</form>
		</div>
		<?php
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( 'atl_meta_box', 'atl_meta_box_nonce' );
		$value = get_post_meta( $post->ID, self::META_OFF, true );
		?>
		<label>
			<input type="checkbox" name="disable_auto_linking" value="1" <?php checked( $value, '1' ); ?>>
			<?php esc_html_e( 'Disable auto-linking for this post', 'auto-tag-linker' ); ?>
		</label>
		<?php
	}

	public function add_meta_box() {
		foreach ( (array) $this->get_option( 'enabled_post_types' ) as $screen ) {
			add_meta_box(
				'atl_meta_box',
				__( 'Auto Tag Linker', 'auto-tag-linker' ),
				array( $this, 'render_meta_box' ),
				$screen,
				'side'
			);
		}
	}

	public function save_meta_box_data( $post_id ) {
		if ( ! isset( $_POST['atl_meta_box_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['atl_meta_box_nonce'] ) ), 'atl_meta_box' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['disable_auto_linking'] ) ) {
			update_post_meta( $post_id, self::META_OFF, '1' );
		} else {
			delete_post_meta( $post_id, self::META_OFF );
		}
	}
}

/**
 * Bootstrap.
 */
function auto_tag_linker_init() {
	new AutoTagLinker();
}
add_action( 'plugins_loaded', 'auto_tag_linker_init' );

/**
 * Activation: store default settings once.
 */
function auto_tag_linker_activate() {
	add_option( AutoTagLinker::OPTION, AutoTagLinker::defaults() );
}
register_activation_hook( __FILE__, 'auto_tag_linker_activate' );

/**
 * Deactivation: drop the tag cache.
 */
function auto_tag_linker_deactivate() {
	AutoTagLinker::flush_tag_cache();
}
register_deactivation_hook( __FILE__, 'auto_tag_linker_deactivate' );
