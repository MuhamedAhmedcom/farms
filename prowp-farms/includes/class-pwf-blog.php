<?php
/**
 * Pro WP Farms — Blog conversion engine (1.5.0).
 *
 * Only posts where it is switched on (post metabox, or “All posts” in the settings) change:
 * - Blog Blocks (products carousel, single product, CTA, banner, custom HTML) injected into
 *   the content after heading N / paragraph N / before / after, or in [pwf_blog_sidebar].
 *   Global blocks (all posts or chosen categories) + per-post blocks, with a per-post mode.
 * - Layout A/B/C/D: body class + optional Divi Theme Builder body layout per layout.
 * - Reading progress bar, auto TOC, mobile sticky CTA bar.
 * Shortcodes for Divi templates: see PWF_Blog_Render.
 *
 * @package ProWP_Farms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Blog engine.
 */
class PWF_Blog {

	const META     = 'pwf_post_blog';
	const PIDS     = '_pwf_blog_pids';
	const HANDLE   = 'pwf-blog';
	const LAYOUTS  = array( 'a', 'b', 'c', 'd' );
	const SALES    = array( 'products', 'product', 'cta', 'banner' );
	const MARK     = '<!--pwf-blog-->';

	/** @var bool */
	private static $css_done = false;

	/** @var array<int,array<string,mixed>> Per-request cache of resolved data. */
	private static $memo = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'after_setup_theme', array( __CLASS__, 'register_metabox' ), 26 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'et_theme_builder_template_layouts', array( __CLASS__, 'tb_layouts' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
		add_action( 'csf_' . self::META . '_saved', array( __CLASS__, 'on_post_saved' ), 10, 2 );
		add_action( 'save_post_product', array( __CLASS__, 'on_product_saved' ), 20 );
		add_action( 'csf_pwf_catalog_saved', array( __CLASS__, 'flush' ), 30 );
		PWF_Blog_Render::init();
	}

	// Settings helpers.

	/**
	 * Setting.
	 *
	 * @param string $key Key without the blog_ prefix.
	 * @param mixed  $def Default.
	 * @return mixed
	 */
	public static function opt( $key, $def = null ) {
		return PWF_Options::get( 'blog_' . $key, $def );
	}

	/**
	 * Post settings (metabox).
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	public static function post_meta( $post_id ) {
		$m = get_post_meta( (int) $post_id, self::META, true );
		return is_array( $m ) ? $m : array();
	}

	/**
	 * Is the blog engine on for this post?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_active( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id || 'post' !== get_post_type( $post_id ) ) {
			return false;
		}
		$m = self::post_meta( $post_id );
		if ( isset( $m['enabled'] ) && '' !== (string) $m['enabled'] ) {
			return (bool) filter_var( $m['enabled'], FILTER_VALIDATE_BOOLEAN );
		}
		return PWF_Options::get_bool( 'blog_all_posts', false );
	}

	/**
	 * Current single post (the queried one) when the engine is active for it.
	 *
	 * @return int 0 when not.
	 */
	public static function current() {
		if ( is_admin() || ! is_singular( 'post' ) ) {
			return 0;
		}
		$id = (int) get_queried_object_id();
		return self::is_active( $id ) ? $id : 0;
	}

	/**
	 * Resolved layout for a post (per post → category rule → global default).
	 *
	 * @param int $post_id Post ID.
	 * @return string a|b|c|d
	 */
	public static function layout( $post_id ) {
		$m = self::post_meta( $post_id );
		if ( isset( $m['layout'] ) && in_array( $m['layout'], self::LAYOUTS, true ) ) {
			return $m['layout'];
		}
		$cats  = wp_get_post_categories( (int) $post_id );
		$rules = self::opt( 'layout_rules', array() );
		foreach ( is_array( $rules ) ? $rules : array() as $r ) {
			$rc = isset( $r['cats'] ) ? array_map( 'intval', (array) $r['cats'] ) : array();
			if ( $rc && array_intersect( $rc, $cats ) && isset( $r['layout'] ) && in_array( $r['layout'], self::LAYOUTS, true ) ) {
				return $r['layout'];
			}
		}
		$d = (string) self::opt( 'layout', 'a' );
		return in_array( $d, self::LAYOUTS, true ) ? $d : 'a';
	}

	/**
	 * Element switch for a post: post override (on/off) → global switch.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $el      progress|toc|mcta.
	 * @return bool
	 */
	public static function element( $post_id, $el ) {
		$m = self::post_meta( $post_id );
		$v = isset( $m[ 'el_' . $el ] ) ? (string) $m[ 'el_' . $el ] : 'inherit';
		if ( 'on' === $v || 'off' === $v ) {
			return 'on' === $v;
		}
		return PWF_Options::get_bool( 'blog_el_' . $el, true );
	}

	/**
	 * Normalize one block from CSF data.
	 *
	 * @param array<string,mixed> $b   Raw.
	 * @param string              $uid Stable id.
	 * @return array<string,mixed>|null
	 */
	public static function normalize( $b, $uid ) {
		if ( ! is_array( $b ) ) {
			return null;
		}
		$types = array( 'products', 'product', 'cta', 'banner', 'html' );
		$places = array( 'before', 'heading', 'paragraph', 'after', 'sidebar' );
		$b['uid']       = $uid;
		$b['type']      = isset( $b['type'] ) && in_array( $b['type'], $types, true ) ? $b['type'] : 'cta';
		$b['placement'] = isset( $b['placement'] ) && in_array( $b['placement'], $places, true ) ? $b['placement'] : 'after';
		$b['n']         = max( 1, isset( $b['n'] ) ? absint( $b['n'] ) : 1 );
		$b['level']     = isset( $b['level'] ) && in_array( $b['level'], array( 'h2', 'h3', 'any' ), true ) ? $b['level'] : 'h2';
		$b['fallback']  = isset( $b['fallback'] ) && 'skip' === $b['fallback'] ? 'skip' : 'after';
		$dev            = isset( $b['devices'] ) ? (array) $b['devices'] : array( 'd', 't', 'm' );
		$b['devices']   = array_values( array_intersect( array( 'd', 't', 'm' ), $dev ) );
		$b['on']        = ! isset( $b['on'] ) || (bool) filter_var( $b['on'], FILTER_VALIDATE_BOOLEAN );
		return $b;
	}

	/**
	 * Resolved, ordered blocks for a post (globals by category + post blocks, mode, sales cap).
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function blocks( $post_id ) {
		$post_id = (int) $post_id;
		if ( isset( self::$memo[ $post_id ]['blocks'] ) ) {
			return self::$memo[ $post_id ]['blocks'];
		}
		$m     = self::post_meta( $post_id );
		$mode  = isset( $m['mode'] ) && in_array( $m['mode'], array( 'inherit', 'add', 'replace', 'none' ), true ) ? $m['mode'] : 'add';
		$skip  = isset( $m['skip'] ) ? array_map( 'strval', (array) $m['skip'] ) : array();
		$cats  = wp_get_post_categories( $post_id );
		$list  = array();
		if ( 'inherit' === $mode || 'add' === $mode ) {
			foreach ( (array) self::opt( 'blocks', array() ) as $i => $g ) {
				$b = self::normalize( $g, 'g' . $i );
				if ( ! $b || in_array( $b['uid'], $skip, true ) ) {
					continue;
				}
				if ( isset( $g['where'] ) && 'cats' === $g['where'] ) {
					$gc = isset( $g['cats'] ) ? array_map( 'intval', (array) $g['cats'] ) : array();
					if ( ! array_intersect( $gc, $cats ) ) {
						continue;
					}
				}
				$list[] = $b;
			}
		}
		if ( 'add' === $mode || 'replace' === $mode ) {
			foreach ( isset( $m['blocks'] ) ? (array) $m['blocks'] : array() as $i => $p ) {
				$b = self::normalize( $p, 'p' . $i );
				if ( $b ) {
					$list[] = $b;
				}
			}
		}
		$max   = max( 0, (int) self::opt( 'max_sales', 3 ) );
		$sales = 0;
		$out   = array();
		foreach ( $list as $b ) {
			if ( ! $b['on'] || ! $b['devices'] ) {
				continue;
			}
			if ( 'sidebar' !== $b['placement'] && in_array( $b['type'], self::SALES, true ) ) {
				if ( $sales >= $max ) {
					continue;
				}
				++$sales;
			}
			$out[] = $b;
		}
		self::$memo[ $post_id ]['blocks'] = $out;
		return $out;
	}

	/**
	 * Clear per-request memo (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$memo     = array();
		self::$css_done = false;
		PWF_Blog_Render::reset();
	}

	// Content.

	/**
	 * Headings with ids for a post (shared by the inline and the sidebar TOC).
	 *
	 * @param string $html Content HTML.
	 * @return array<int,array<string,mixed>>
	 */
	public static function headings( $html ) {
		if ( ! class_exists( 'PWF_Blog_Scan' ) ) {
			return array();
		}
		return PWF_Blog_Scan::with_ids( PWF_Blog_Scan::scan( $html ) );
	}

	/**
	 * TOC items for the current post (from the rendered post content).
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function toc_items( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! isset( self::$memo[ $post_id ]['toc'] ) ) {
			$html                          = wpautop( (string) get_post_field( 'post_content', $post_id ) );
			self::$memo[ $post_id ]['toc'] = self::headings( $html );
		}
		return self::$memo[ $post_id ]['toc'];
	}

	/**
	 * the_content filter: anchors, inline TOC and blocks, inserted at tokenizer offsets.
	 *
	 * @param string $html Content.
	 * @return string
	 */
	public static function filter_content( $html ) {
		$id = self::current();
		if ( ! $id || (int) get_the_ID() !== $id || is_feed() || post_password_required( $id ) || doing_action( 'wp_head' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || false !== strpos( (string) $html, self::MARK ) || ! class_exists( 'PWF_Blog_Scan' ) ) {
			return $html;
		}
		return self::inject( (string) $html, $id );
	}

	/**
	 * Inject into HTML (public for tests).
	 *
	 * @param string $html    Content.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function inject( $html, $post_id ) {
		$scan  = PWF_Blog_Scan::scan( $html );
		$heads = PWF_Blog_Scan::with_ids( $scan );
		$edits = array();
		$seq   = 0;
		foreach ( $heads as $h ) {
			if ( $h['new'] ) {
				$at      = $h['oend'] - 1;
				$at      = '/' === substr( $html, $at - 1, 1 ) ? $at - 1 : $at;
				$edits[] = array( $at, ' id="' . esc_attr( $h['id'] ) . '"', $seq++ );
			}
		}
		$toc = self::element( $post_id, 'toc' ) ? PWF_Blog_Render::toc( $heads, 'inline' ) : '';
		if ( '' !== $toc ) {
			$edits[] = array( $heads[0]['open'], $toc, $seq++ );
		}
		$h2  = array_values( array_filter( $heads, static function ( $h ) { return 2 === $h['level']; } ) );
		$h3  = array_values( array_filter( $heads, static function ( $h ) { return 3 === $h['level']; } ) );
		$len = strlen( $html );
		foreach ( self::blocks( $post_id ) as $b ) {
			if ( 'sidebar' === $b['placement'] ) {
				continue;
			}
			$at = null;
			if ( 'before' === $b['placement'] ) {
				$at = 0;
			} elseif ( 'after' === $b['placement'] ) {
				$at = $len;
			} elseif ( 'paragraph' === $b['placement'] ) {
				$at = isset( $scan['p'][ $b['n'] - 1 ] ) ? $scan['p'][ $b['n'] - 1 ] : null;
			} else {
				$pool = 'h3' === $b['level'] ? $h3 : ( 'any' === $b['level'] ? $heads : $h2 );
				$at   = isset( $pool[ $b['n'] - 1 ] ) ? $pool[ $b['n'] - 1 ]['end'] : null;
			}
			if ( null === $at ) {
				if ( 'skip' === $b['fallback'] ) {
					continue;
				}
				$at = $len;
			}
			$out = PWF_Blog_Render::block( $b, $post_id, $at === $len );
			if ( '' !== $out ) {
				$edits[] = array( $at, $out, $seq++ );
			}
		}
		return self::MARK . PWF_Blog_Scan::apply( $html, $edits );
	}

	// Front-end chrome.

	/**
	 * Enqueue CSS/JS on active single posts (other pages only via shortcodes).
	 *
	 * @return void
	 */
	public static function enqueue() {
		self::register_assets();
		if ( self::current() && ! PWF_Store_UX::is_builder() ) {
			wp_enqueue_style( self::HANDLE );
			wp_enqueue_script( self::HANDLE );
			self::$css_done = true;
		}
	}

	/**
	 * Register assets.
	 *
	 * @return void
	 */
	public static function register_assets() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		wp_register_style( self::HANDLE, PWF_PLUGIN_URL . 'assets/css/pwf-blog.css', array(), PWF_Store_UX::asset_ver( 'assets/css/pwf-blog.css' ) );
		wp_register_script( self::HANDLE, PWF_PLUGIN_URL . 'assets/js/pwf-blog.js', array(), PWF_Store_UX::asset_ver( 'assets/js/pwf-blog.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		$track = (string) self::opt( 'track', 'off' );
		$cfg   = array(
			'track' => in_array( $track, array( 'dl', 'gtag' ), true ) ? $track : '',
			'i18n'  => array(
				'copied' => __( 'Link copied', 'prowp-farms' ),
				'prev'   => __( 'Previous', 'prowp-farms' ),
				'next'   => __( 'Next', 'prowp-farms' ),
			),
		);
		wp_add_inline_script( self::HANDLE, 'window.pwfBlog=' . wp_json_encode( $cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * For shortcodes outside active posts: enqueue JS and print the CSS link once.
	 *
	 * @return string
	 */
	public static function need_assets() {
		self::register_assets();
		if ( PWF_Store_UX::is_builder() ) {
			return self::$css_done ? '' : self::css_link();
		}
		wp_enqueue_script( self::HANDLE );
		return self::css_link();
	}

	/**
	 * CSS link (once).
	 *
	 * @return string
	 */
	private static function css_link() {
		if ( self::$css_done || wp_style_is( self::HANDLE, 'enqueued' ) ) {
			return '';
		}
		self::$css_done = true;
		$href = add_query_arg( 'ver', PWF_Store_UX::asset_ver( 'assets/css/pwf-blog.css' ), PWF_PLUGIN_URL . 'assets/css/pwf-blog.css' );
		return '<link rel="stylesheet" id="pwf-blog-css" href="' . esc_url( $href ) . '" media="all">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
	}

	/**
	 * Body classes.
	 *
	 * @param array<int,string> $c Classes.
	 * @return array<int,string>
	 */
	public static function body_class( $c ) {
		$id = self::current();
		if ( $id ) {
			$c[] = 'pwf-blog';
			$c[] = 'pwf-layout-' . self::layout( $id );
		}
		return $c;
	}

	/**
	 * Divi TB: swap the body layout when a layout has a mapped Theme Builder body layout.
	 *
	 * @param array<string,mixed> $layouts Layouts.
	 * @return array<string,mixed>
	 */
	public static function tb_layouts( $layouts ) {
		if ( ! is_array( $layouts ) || ! defined( 'ET_THEME_BUILDER_BODY_LAYOUT_POST_TYPE' ) ) {
			return $layouts;
		}
		$id = self::current();
		if ( ! $id ) {
			return $layouts;
		}
		$bl = absint( self::opt( 'tb_' . self::layout( $id ), 0 ) );
		if ( $bl && ET_THEME_BUILDER_BODY_LAYOUT_POST_TYPE === get_post_type( $bl ) && 'publish' === get_post_status( $bl ) ) {
			$layouts[ ET_THEME_BUILDER_BODY_LAYOUT_POST_TYPE ] = array(
				'id'       => $bl,
				'enabled'  => true,
				'override' => true,
			);
		}
		return $layouts;
	}

	/**
	 * Footer: progress bar + mobile CTA bar.
	 *
	 * @return void
	 */
	public static function footer() {
		$id = self::current();
		if ( ! $id || PWF_Store_UX::is_builder() ) {
			return;
		}
		if ( self::element( $id, 'progress' ) ) {
			echo PWF_Blog_Render::progress(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderer.
		}
		if ( self::element( $id, 'mcta' ) ) {
			echo PWF_Blog_Render::mobile_cta( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderer.
		}
	}

	// Cache.

	/**
	 * Cache version (bumped on settings / product changes).
	 *
	 * @return int
	 */
	public static function ver() {
		return (int) get_option( 'pwf_blog_ver', 1 );
	}

	/**
	 * Bump cache version.
	 *
	 * @return void
	 */
	public static function flush() {
		update_option( 'pwf_blog_ver', self::ver() + 1, true );
	}

	/**
	 * Post metabox saved: index chosen products, purge the post.
	 *
	 * @param array<string,mixed> $data    Saved data.
	 * @param int                 $post_id Post ID.
	 * @return void
	 */
	public static function on_post_saved( $data, $post_id ) {
		$ids = array();
		foreach ( isset( $data['blocks'] ) ? (array) $data['blocks'] : array() as $b ) {
			foreach ( array( 'ids', 'product' ) as $k ) {
				if ( ! empty( $b[ $k ] ) ) {
					$ids = array_merge( $ids, array_map( 'absint', (array) $b[ $k ] ) );
				}
			}
		}
		$ids = array_unique( array_filter( $ids ) );
		if ( $ids ) {
			update_post_meta( (int) $post_id, self::PIDS, '|' . implode( '|', $ids ) . '|' );
		} else {
			delete_post_meta( (int) $post_id, self::PIDS );
		}
		self::flush();
		PWF_Cache::purge_url( (string) get_permalink( (int) $post_id ), 'blog post settings' );
	}

	/**
	 * Product saved: bump cache, purge posts that show it.
	 *
	 * @param int $product_id Product.
	 * @return void
	 */
	public static function on_product_saved( $product_id ) {
		self::flush();
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'meta_query'     => array( array( 'key' => self::PIDS, 'value' => '|' . absint( $product_id ) . '|', 'compare' => 'LIKE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		foreach ( $posts as $p ) {
			PWF_Cache::purge_url( (string) get_permalink( (int) $p ), 'blog product' );
		}
	}

	// Admin.

	/**
	 * Layout choices.
	 *
	 * @return array<string,string>
	 */
	public static function layout_options() {
		return array(
			'a' => __( 'A · Magazine', 'prowp-farms' ),
			'b' => __( 'B · Long-read', 'prowp-farms' ),
			'c' => __( 'C · Shop', 'prowp-farms' ),
			'd' => __( 'D · Guide', 'prowp-farms' ),
		);
	}

	/**
	 * Block fields (shared by settings and metabox).
	 *
	 * @param bool $global Settings (adds “where”).
	 * @return array<int,array<string,mixed>>
	 */
	public static function block_fields( $global ) {
		$dep = static function ( $type ) {
			return array( 'type', 'any', $type );
		};
		$f = array(
			array( 'id' => 'label', 'type' => 'text', 'title' => __( 'Name (admin and tracking)', 'prowp-farms' ) ),
			array( 'id' => 'on', 'type' => 'switcher', 'title' => __( 'Enable', 'prowp-farms' ), 'default' => true ),
			array(
				'id'      => 'type',
				'type'    => 'button_set',
				'title'   => __( 'Block type', 'prowp-farms' ),
				'options' => array(
					'products' => __( 'Products carousel', 'prowp-farms' ),
					'product'  => __( 'Product card', 'prowp-farms' ),
					'cta'      => __( 'Call to action', 'prowp-farms' ),
					'banner'   => __( 'Banner', 'prowp-farms' ),
					'html'     => __( 'HTML / shortcode', 'prowp-farms' ),
				),
				'default' => 'cta',
			),
			array(
				'id'      => 'placement',
				'type'    => 'button_set',
				'title'   => __( 'Position', 'prowp-farms' ),
				'options' => array(
					'before'    => __( 'Before content', 'prowp-farms' ),
					'heading'   => __( 'After heading N', 'prowp-farms' ),
					'paragraph' => __( 'After paragraph N', 'prowp-farms' ),
					'after'     => __( 'After content', 'prowp-farms' ),
					'sidebar'   => __( 'Sidebar', 'prowp-farms' ),
				),
				'default' => 'heading',
			),
			array( 'id' => 'n', 'type' => 'number', 'title' => 'N', 'default' => 2, 'attributes' => array( 'min' => 1 ), 'dependency' => array( 'placement', 'any', 'heading,paragraph' ) ),
			array(
				'id'         => 'level',
				'type'       => 'button_set',
				'title'      => __( 'Heading level', 'prowp-farms' ),
				'options'    => array( 'h2' => 'H2', 'h3' => 'H3', 'any' => __( 'H2 or H3', 'prowp-farms' ) ),
				'default'    => 'h2',
				'dependency' => array( 'placement', '==', 'heading' ),
			),
			array(
				'id'         => 'fallback',
				'type'       => 'button_set',
				'title'      => __( 'If the post is shorter', 'prowp-farms' ),
				'options'    => array( 'after' => __( 'Show after content', 'prowp-farms' ), 'skip' => __( 'Do not show', 'prowp-farms' ) ),
				'default'    => 'after',
				'dependency' => array( 'placement', 'any', 'heading,paragraph' ),
			),
			array(
				'id'       => 'devices',
				'type'     => 'button_set',
				'multiple' => true,
				'title'    => __( 'Devices', 'prowp-farms' ),
				'options'  => array( 'd' => __( 'Desktop', 'prowp-farms' ), 't' => __( 'Tablet', 'prowp-farms' ), 'm' => __( 'Phone', 'prowp-farms' ) ),
				'default'  => array( 'd', 't', 'm' ),
			),
			array( 'id' => 'title', 'type' => 'text', 'title' => __( 'Title', 'prowp-farms' ), 'dependency' => array( 'type', 'any', 'products,cta' ) ),
			array(
				'id'         => 'source',
				'type'       => 'button_set',
				'title'      => __( 'Products', 'prowp-farms' ),
				'options'    => array(
					'manual' => __( 'Choose', 'prowp-farms' ),
					'cat'    => __( 'Category', 'prowp-farms' ),
					'tag'    => __( 'Tag', 'prowp-farms' ),
					'sale'   => __( 'On sale', 'prowp-farms' ),
					'best'   => __( 'Best selling', 'prowp-farms' ),
					'new'    => __( 'Newest', 'prowp-farms' ),
				),
				'default'    => 'manual',
				'dependency' => $dep( 'products' ),
			),
			array(
				'id'          => 'ids',
				'type'        => 'select',
				'title'       => __( 'Products (drag to order)', 'prowp-farms' ),
				'chosen'      => true,
				'multiple'    => true,
				'sortable'    => true,
				'ajax'        => true,
				'options'     => 'posts',
				'query_args'  => array( 'post_type' => 'product' ),
				'placeholder' => __( 'Search products', 'prowp-farms' ),
				'dependency'  => array( 'type|source', '==|==', 'products|manual' ),
			),
			array(
				'id'         => 'cat',
				'type'       => 'select',
				'title'      => __( 'Product category', 'prowp-farms' ),
				'options'    => 'categories',
				'query_args' => array( 'taxonomy' => 'product_cat' ),
				'dependency' => array( 'type|source', '==|==', 'products|cat' ),
			),
			array(
				'id'         => 'tag',
				'type'       => 'select',
				'title'      => __( 'Product tag', 'prowp-farms' ),
				'options'    => 'categories',
				'query_args' => array( 'taxonomy' => 'product_tag' ),
				'dependency' => array( 'type|source', '==|==', 'products|tag' ),
			),
			array( 'id' => 'limit', 'type' => 'number', 'title' => __( 'Number of products', 'prowp-farms' ), 'default' => 6, 'attributes' => array( 'min' => 1, 'max' => 12 ), 'dependency' => $dep( 'products' ) ),
			array(
				'id'         => 'display',
				'type'       => 'button_set',
				'title'      => __( 'Display', 'prowp-farms' ),
				'options'    => array( 'carousel' => __( 'Carousel', 'prowp-farms' ), 'grid' => __( 'Grid', 'prowp-farms' ) ),
				'default'    => 'carousel',
				'dependency' => $dep( 'products' ),
			),
			array(
				'id'          => 'product',
				'type'        => 'select',
				'title'       => __( 'Product', 'prowp-farms' ),
				'chosen'      => true,
				'ajax'        => true,
				'options'     => 'posts',
				'query_args'  => array( 'post_type' => 'product' ),
				'placeholder' => __( 'Search products', 'prowp-farms' ),
				'dependency'  => $dep( 'product' ),
			),
			array(
				'id'         => 'shape',
				'type'       => 'button_set',
				'title'      => __( 'Card shape', 'prowp-farms' ),
				'options'    => array( 'row' => __( 'Horizontal', 'prowp-farms' ), 'col' => __( 'Vertical', 'prowp-farms' ) ),
				'default'    => 'row',
				'dependency' => $dep( 'product' ),
			),
			array( 'id' => 'text', 'type' => 'textarea', 'title' => __( 'Text', 'prowp-farms' ), 'desc' => __( 'Variables: {price} today’s price, {areas} delivery areas from WooCommerce shipping zones, {title} post title.', 'prowp-farms' ), 'dependency' => $dep( 'cta' ) ),
			array( 'id' => 'btn', 'type' => 'text', 'title' => __( 'Button text', 'prowp-farms' ), 'dependency' => $dep( 'cta' ) ),
			array(
				'id'         => 'link_type',
				'type'       => 'button_set',
				'title'      => __( 'Button link', 'prowp-farms' ),
				'options'    => array( 'whatsapp' => 'WhatsApp', 'product' => __( 'Product', 'prowp-farms' ), 'page' => __( 'Page', 'prowp-farms' ), 'url' => __( 'Custom link', 'prowp-farms' ) ),
				'default'    => 'whatsapp',
				'dependency' => $dep( 'cta' ),
			),
			array(
				'id'          => 'link_product',
				'type'        => 'select',
				'title'       => __( 'Product', 'prowp-farms' ),
				'chosen'      => true,
				'ajax'        => true,
				'options'     => 'posts',
				'query_args'  => array( 'post_type' => 'product' ),
				'dependency'  => array( 'type|link_type', '==|==', 'cta|product' ),
			),
			array( 'id' => 'link_page', 'type' => 'select', 'title' => __( 'Page', 'prowp-farms' ), 'options' => 'pages', 'dependency' => array( 'type|link_type', '==|==', 'cta|page' ) ),
			array( 'id' => 'link_url', 'type' => 'text', 'title' => __( 'Link', 'prowp-farms' ), 'dependency' => array( 'type|link_type', '==|==', 'cta|url' ) ),
			array(
				'id'         => 'style',
				'type'       => 'button_set',
				'title'      => __( 'Style', 'prowp-farms' ),
				'options'    => array( 'primary' => __( 'Primary', 'prowp-farms' ), 'soft' => __( 'Soft', 'prowp-farms' ), 'dark' => __( 'Dark', 'prowp-farms' ), 'gold' => __( 'Gold', 'prowp-farms' ) ),
				'default'    => 'soft',
				'dependency' => $dep( 'cta' ),
			),
			array( 'id' => 'img_d', 'type' => 'media', 'title' => __( 'Desktop image', 'prowp-farms' ), 'library' => 'image', 'dependency' => $dep( 'banner' ) ),
			array( 'id' => 'img_m', 'type' => 'media', 'title' => __( 'Phone image', 'prowp-farms' ), 'library' => 'image', 'dependency' => $dep( 'banner' ) ),
			array( 'id' => 'alt', 'type' => 'text', 'title' => __( 'Alternative text', 'prowp-farms' ), 'dependency' => $dep( 'banner' ) ),
			array( 'id' => 'href', 'type' => 'text', 'title' => __( 'Link', 'prowp-farms' ), 'dependency' => $dep( 'banner' ) ),
			array( 'id' => 'code', 'type' => 'code_editor', 'title' => __( 'HTML or shortcode', 'prowp-farms' ), 'settings' => array( 'mode' => 'htmlmixed' ), 'sanitize' => false, 'dependency' => $dep( 'html' ) ),
		);
		if ( $global ) {
			$f[] = array(
				'id'      => 'where',
				'type'    => 'button_set',
				'title'   => __( 'Show in', 'prowp-farms' ),
				'options' => array( 'all' => __( 'All enabled posts', 'prowp-farms' ), 'cats' => __( 'Categories', 'prowp-farms' ) ),
				'default' => 'all',
			);
			$f[] = array( 'id' => 'cats', 'type' => 'select', 'title' => __( 'Categories', 'prowp-farms' ), 'chosen' => true, 'multiple' => true, 'options' => 'categories', 'dependency' => array( 'where', '==', 'cats' ) );
		}
		return $f;
	}

	/** Sidebar cards (key => default). Order is the render order. */
	const SIDE = array( 'cta' => 'on', 'steps' => 'on', 'toc' => 'on', 'products' => 'on', 'areas' => 'on', 'trust' => 'on', 'contact' => 'on', 'share' => 'on' );

	/**
	 * Default 3 order steps (translatable; one per line).
	 *
	 * @return string
	 */
	public static function default_steps() {
		return __( "Choose your animal and the weight that suits you\nPick slaughter, cutting and packing options\nConfirm your order and we deliver it to your door", 'prowp-farms' );
	}

	/**
	 * Default trust points (translatable; facts, no figures).
	 *
	 * @return string
	 */
	public static function default_trust() {
		$source     = "Animals raised on our own farm\nHealthy animals checked by a veterinarian\nSlaughter by Islamic rites on the day you choose\nCutting and packing the way you like";
		$translated = __( $source, 'prowp-farms' );
		if ( $translated !== $source ) {
			return $translated;
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( is_string( $locale ) && 0 === strpos( $locale, 'ar' ) ) {
			return "مواشي متربية في مزرعتنا\nحيوانات سليمة بكشف بيطري\nذبح شرعي في اليوم اللي تختاره\nتقطيع وتغليف على مزاجك";
		}
		return $translated;
	}

	/**
	 * Is a sidebar card on?
	 *
	 * @param string $k Key.
	 * @return bool
	 */
	public static function side_on( $k ) {
		return 'on' === PWF_Options::get_string( 'blog_side_' . $k . '_on', self::SIDE[ $k ] ?? 'off' );
	}

	/**
	 * Blog › Sidebar section (existing keys kept; new keys blog_side_*).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function sidebar_fields() {
		$io  = array( 'on' => __( 'On', 'prowp-farms' ), 'off' => __( 'Off', 'prowp-farms' ) );
		$old = array();
		foreach ( self::csf_fields() as $f ) {
			if ( isset( $f['id'] ) ) {
				$old[ $f['id'] ] = $f;
			}
		}
		$on   = static function ( $k, $title, $desc = '' ) use ( $io ) {
			return array( 'id' => 'blog_side_' . $k . '_on', 'type' => 'button_set', 'title' => $title, 'desc' => $desc, 'options' => $io, 'default' => self::SIDE[ $k ] );
		};
		$dep  = static function ( $k ) {
			return array( 'blog_side_' . $k . '_on', '==', 'on' );
		};
		$with = static function ( $f, $k ) use ( $dep ) {
			$f['dependency'] = $dep( $k );
			return $f;
		};
		return array(
			array( 'type' => 'submessage', 'style' => 'info', 'content' => esc_html__( 'Used by [pwf_blog_sidebar] in the Divi post templates. Each card can be switched off; a post can still add its own sidebar blocks (a sidebar CTA block replaces the order card). Leave a text empty to use the default in the site language.', 'prowp-farms' ) ),
			array( 'type' => 'subheading', 'content' => esc_html__( 'Order card', 'prowp-farms' ) ),
			$on( 'cta', __( 'Order card', 'prowp-farms' ), __( 'Heading, today’s price, a button to the product category that matches the post, WhatsApp and call.', 'prowp-farms' ) ),
			$with( $old['blog_side_title'], 'cta' ),
			$with( $old['blog_side_text'], 'cta' ),
			$with( $old['blog_side_btn'], 'cta' ),
			array( 'type' => 'subheading', 'content' => esc_html__( 'How to order', 'prowp-farms' ) ),
			$on( 'steps', __( 'How to order (3 steps)', 'prowp-farms' ) ),
			array( 'id' => 'blog_side_steps_title', 'type' => 'text', 'title' => __( 'Heading', 'prowp-farms' ), 'placeholder' => __( 'How to order', 'prowp-farms' ), 'dependency' => $dep( 'steps' ) ),
			array( 'id' => 'blog_side_steps', 'type' => 'textarea', 'title' => __( 'Steps (one per line)', 'prowp-farms' ), 'placeholder' => self::default_steps(), 'attributes' => array( 'rows' => 3 ), 'dependency' => $dep( 'steps' ) ),
			array( 'type' => 'subheading', 'content' => esc_html__( 'Contents and products', 'prowp-farms' ) ),
			$on( 'toc', __( 'Table of contents', 'prowp-farms' ), __( 'Collapsed to 5 items with “Show all”; the current heading is highlighted.', 'prowp-farms' ) ),
			$on( 'products', __( 'Featured products', 'prowp-farms' ), __( 'From the post’s product blocks, else the matching product category, else best sellers.', 'prowp-farms' ) ),
			array( 'id' => 'blog_side_products_n', 'type' => 'button_set', 'title' => __( 'Number of products', 'prowp-farms' ), 'options' => array( '1' => '1', '2' => '2', '3' => '3' ), 'default' => '2', 'dependency' => $dep( 'products' ) ),
			array( 'id' => 'blog_side_products_title', 'type' => 'text', 'title' => __( 'Heading', 'prowp-farms' ), 'placeholder' => __( 'Featured products', 'prowp-farms' ), 'dependency' => $dep( 'products' ) ),
			array( 'type' => 'subheading', 'content' => esc_html__( 'Delivery and trust', 'prowp-farms' ) ),
			$on( 'areas', __( 'Delivery areas', 'prowp-farms' ), __( 'Governorates from the WooCommerce shipping zones (never typed by hand).', 'prowp-farms' ) ),
			array( 'id' => 'blog_side_areas_title', 'type' => 'text', 'title' => __( 'Heading', 'prowp-farms' ), 'placeholder' => __( 'We deliver to', 'prowp-farms' ), 'dependency' => $dep( 'areas' ) ),
			$on( 'trust', __( 'Trust points', 'prowp-farms' ) ),
			$with( $old['blog_brand'], 'trust' ),
			$with( array_merge( $old['blog_trust'], array( 'placeholder' => self::default_trust(), 'desc' => __( 'One per line. Facts only: no numbers or reviews you cannot prove.', 'prowp-farms' ) ) ), 'trust' ),
			array( 'type' => 'subheading', 'content' => esc_html__( 'Contact and share', 'prowp-farms' ) ),
			$on( 'contact', __( 'Contact card', 'prowp-farms' ), __( 'Shown when a WhatsApp or call number is set.', 'prowp-farms' ) ),
			array( 'id' => 'blog_side_contact_title', 'type' => 'text', 'title' => __( 'Heading', 'prowp-farms' ), 'placeholder' => __( 'Have a question?', 'prowp-farms' ), 'dependency' => $dep( 'contact' ) ),
			array( 'id' => 'blog_side_contact_text', 'type' => 'text', 'title' => __( 'Text', 'prowp-farms' ), 'placeholder' => __( 'Our team helps you choose the right animal and weight.', 'prowp-farms' ), 'dependency' => $dep( 'contact' ) ),
			array(
				'type'    => 'notice',
				'style'   => 'info',
				'content' => __( 'رقم الاتصال يُؤخذ من «بيانات التواصل». الحقل القديم يُقرأ فقط إذا كان مختلفاً؛ فارغ = يستخدم بيانات التواصل.', 'prowp-farms' ),
			),
			$on( 'share', __( 'Share buttons', 'prowp-farms' ) ),
		);
	}

	/**
	 * Settings section fields.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function csf_fields() {
		$tb = array( '' => __( 'Template assigned in Divi', 'prowp-farms' ) );
		if ( is_admin() && defined( 'ET_THEME_BUILDER_BODY_LAYOUT_POST_TYPE' ) ) {
			foreach ( get_posts( array( 'post_type' => ET_THEME_BUILDER_BODY_LAYOUT_POST_TYPE, 'posts_per_page' => 100, 'post_status' => 'publish', 'no_found_rows' => true ) ) as $p ) {
				$tb[ (string) $p->ID ] = $p->post_title . ' (#' . $p->ID . ')';
			}
		}
		$el = static function ( $id, $title, $desc = '' ) {
			return array( 'id' => 'blog_el_' . $id, 'type' => 'switcher', 'title' => $title, 'desc' => $desc, 'default' => true );
		};
		$fields = array(
			array( 'type' => 'submessage', 'style' => 'info', 'content' => esc_html__( 'Nothing changes on a post until it is switched on in its “Pro WP Farms — Blog” box, or “All posts” below is on. Shortcodes for Divi templates: [pwf_blog_sidebar] [pwf_toc] [pwf_reading_time] [pwf_share] [pwf_author_box] [pwf_related] [pwf_products_carousel].', 'prowp-farms' ) ),
			array( 'id' => 'blog_all_posts', 'type' => 'switcher', 'title' => __( 'All posts', 'prowp-farms' ), 'desc' => __( 'Off: only posts switched on in their box.', 'prowp-farms' ), 'default' => false ),
			array( 'id' => 'blog_layout', 'type' => 'button_set', 'title' => __( 'Default layout', 'prowp-farms' ), 'options' => self::layout_options(), 'default' => 'a' ),
			array(
				'id'           => 'blog_layout_rules',
				'type'         => 'group',
				'title'        => __( 'Layout by category', 'prowp-farms' ),
				'button_title' => __( 'Add rule', 'prowp-farms' ),
				'fields'       => array(
					array( 'id' => 'cats', 'type' => 'select', 'title' => __( 'Categories', 'prowp-farms' ), 'chosen' => true, 'multiple' => true, 'options' => 'categories' ),
					array( 'id' => 'layout', 'type' => 'button_set', 'title' => __( 'Layout', 'prowp-farms' ), 'options' => self::layout_options(), 'default' => 'c' ),
				),
			),
			array( 'type' => 'subheading', 'content' => __( 'Divi Theme Builder body layout per layout', 'prowp-farms' ) ),
		);
		foreach ( self::layout_options() as $k => $label ) {
			$fields[] = array( 'id' => 'blog_tb_' . $k, 'type' => 'select', 'title' => $label, 'options' => $tb, 'default' => '' );
		}
		return array_merge(
			$fields,
			array(
				array( 'type' => 'subheading', 'content' => __( 'Blocks for all enabled posts', 'prowp-farms' ) ),
				array( 'id' => 'blog_max_sales', 'type' => 'number', 'title' => __( 'Maximum sales blocks per post', 'prowp-farms' ), 'desc' => __( 'Products, product card, CTA and banner inside the content. Sidebar blocks are not counted.', 'prowp-farms' ), 'default' => 3, 'attributes' => array( 'min' => 0, 'max' => 6 ) ),
				array( 'id' => 'blog_blocks', 'type' => 'group', 'title' => __( 'Blocks', 'prowp-farms' ), 'button_title' => __( 'Add block', 'prowp-farms' ), 'accordion_title_by' => array( 'label', 'type' ), 'fields' => self::block_fields( true ) ),
				array( 'type' => 'subheading', 'content' => __( 'Elements', 'prowp-farms' ) ),
				$el( 'progress', __( 'Reading progress bar', 'prowp-farms' ) ),
				$el( 'toc', __( 'Table of contents', 'prowp-farms' ), __( 'Before the first heading when the post has 3 headings or more. Collapsible on phones; hidden on desktop when [pwf_toc] is in the sidebar.', 'prowp-farms' ) ),
				$el( 'mcta', __( 'Phone bottom bar (WhatsApp / order)', 'prowp-farms' ), __( 'Phones only, after 30% of scrolling; hides when the CTA after the content is on screen.', 'prowp-farms' ) ),
				array( 'id' => 'blog_order_url', 'type' => 'text', 'title' => __( 'Order button link', 'prowp-farms' ), 'desc' => __( 'Empty: the shop page.', 'prowp-farms' ) ),
				array( 'id' => 'blog_order_label', 'type' => 'text', 'title' => __( 'Order button text', 'prowp-farms' ), 'placeholder' => __( 'Order now', 'prowp-farms' ) ),
				array( 'id' => 'blog_wa_msg', 'type' => 'text', 'title' => __( 'WhatsApp message', 'prowp-farms' ), 'desc' => __( 'Variables: {title} post title, {url} link. The number comes from the WhatsApp setting of the calculator.', 'prowp-farms' ), 'placeholder' => __( 'Hello, I read “{title}” and would like to order {url}', 'prowp-farms' ) ),
				array( 'id' => 'blog_side_title', 'type' => 'text', 'title' => __( 'Sidebar CTA heading', 'prowp-farms' ), 'placeholder' => __( 'Book your sacrifice now', 'prowp-farms' ), 'desc' => __( 'Tokens: {title} {price} {areas}. A CTA block placed in the sidebar of a post replaces this card there.', 'prowp-farms' ) ),
				array( 'id' => 'blog_side_text', 'type' => 'text', 'title' => __( 'Sidebar CTA text', 'prowp-farms' ) ),
				array( 'id' => 'blog_side_btn', 'type' => 'text', 'title' => __( 'Sidebar CTA button', 'prowp-farms' ), 'placeholder' => __( 'Choose your sacrifice', 'prowp-farms' ), 'desc' => __( 'Links to the product category of the post’s product blocks, else the shop.', 'prowp-farms' ) ),
				array( 'id' => 'blog_brand', 'type' => 'text', 'title' => __( 'Brand display name', 'prowp-farms' ), 'placeholder' => get_bloginfo( 'name' ), 'desc' => __( 'Used in “Why …?”. Empty uses the site name.', 'prowp-farms' ) ),
				array( 'id' => 'blog_phone', 'type' => 'text', 'title' => __( 'Call number (sidebar)', 'prowp-farms' ), 'desc' => __( 'Empty hides the call button. WhatsApp uses the calculator WhatsApp number; empty hides it.', 'prowp-farms' ), 'attributes' => array( 'inputmode' => 'tel', 'dir' => 'ltr' ) ),
				array( 'id' => 'blog_trust', 'type' => 'textarea', 'title' => __( 'Trust lines (one per line)', 'prowp-farms' ), 'desc' => __( 'Shown under the delivery areas, which come from WooCommerce shipping zones.', 'prowp-farms' ), 'placeholder' => __( "Healthy animals checked by a veterinarian\nSlaughter, cutting and packing on request", 'prowp-farms' ) ),
				array( 'id' => 'blog_autoplay', 'type' => 'button_set', 'title' => __( 'Carousel autoplay', 'prowp-farms' ), 'desc' => __( 'Pauses on hover and keyboard focus; never runs when the visitor prefers reduced motion.', 'prowp-farms' ), 'options' => array( 'off' => __( 'Off', 'prowp-farms' ), 'on' => __( 'On', 'prowp-farms' ) ), 'default' => 'off' ),
				array( 'id' => 'blog_autoplay_ms', 'type' => 'number', 'title' => __( 'Autoplay interval (ms)', 'prowp-farms' ), 'default' => 5000, 'attributes' => array( 'min' => 3000, 'step' => 500 ), 'dependency' => array( 'blog_autoplay', '==', 'on' ) ),
				array( 'id' => 'blog_wpm', 'type' => 'number', 'title' => __( 'Reading speed (words per minute)', 'prowp-farms' ), 'default' => 180 ),
				array( 'id' => 'blog_related_by', 'type' => 'button_set', 'title' => __( 'Related posts by', 'prowp-farms' ), 'options' => array( 'cat' => __( 'Category', 'prowp-farms' ), 'tag' => __( 'Tag', 'prowp-farms' ) ), 'default' => 'cat' ),
				array( 'id' => 'blog_track', 'type' => 'button_set', 'title' => __( 'Click tracking (GA4)', 'prowp-farms' ), 'options' => array( 'off' => __( 'Off', 'prowp-farms' ), 'dl' => 'dataLayer', 'gtag' => 'gtag' ), 'default' => 'off' ),
			)
		);
	}

	/**
	 * Post metabox.
	 *
	 * @return void
	 */
	public static function register_metabox() {
		if ( ! class_exists( 'CSF' ) ) {
			return;
		}
		$io = array( 'inherit' => __( 'Inherit', 'prowp-farms' ), 'on' => __( 'On', 'prowp-farms' ), 'off' => __( 'Off', 'prowp-farms' ) );
		CSF::createMetabox(
			self::META,
			array(
				'title'     => __( 'Pro WP Farms — Blog', 'prowp-farms' ),
				'post_type' => 'post',
				'context'   => 'normal',
				'data_type' => 'serialize',
				'theme'     => 'light',
			)
		);
		$skip = array();
		foreach ( (array) self::opt( 'blocks', array() ) as $i => $g ) {
			$skip[ 'g' . $i ] = ( ! empty( $g['label'] ) ? $g['label'] : '#' . ( $i + 1 ) ) . ( isset( $g['type'] ) ? ' · ' . $g['type'] : '' );
		}
		CSF::createSection(
			self::META,
			array(
				'fields' => array(
					array( 'id' => 'enabled', 'type' => 'button_set', 'title' => __( 'Blog engine on this post', 'prowp-farms' ), 'options' => array( '' => __( 'Inherit', 'prowp-farms' ), '1' => __( 'On', 'prowp-farms' ), '0' => __( 'Off', 'prowp-farms' ) ), 'default' => '' ),
					array( 'id' => 'layout', 'type' => 'button_set', 'title' => __( 'Layout', 'prowp-farms' ), 'options' => array( 'inherit' => __( 'Inherit', 'prowp-farms' ) ) + self::layout_options(), 'default' => 'inherit' ),
					array(
						'id'      => 'mode',
						'type'    => 'button_set',
						'title'   => __( 'Blocks', 'prowp-farms' ),
						'options' => array( 'inherit' => __( 'General only', 'prowp-farms' ), 'add' => __( 'General + this post', 'prowp-farms' ), 'replace' => __( 'This post only', 'prowp-farms' ), 'none' => __( 'None', 'prowp-farms' ) ),
						'default' => 'add',
					),
					array( 'id' => 'skip', 'type' => 'checkbox', 'title' => __( 'Hide general blocks', 'prowp-farms' ), 'options' => $skip, 'dependency' => array( 'mode', 'any', 'inherit,add' ) ),
					array( 'id' => 'blocks', 'type' => 'group', 'title' => __( 'Blocks of this post', 'prowp-farms' ), 'button_title' => __( 'Add block', 'prowp-farms' ), 'accordion_title_by' => array( 'label', 'type' ), 'fields' => self::block_fields( false ), 'dependency' => array( 'mode', 'any', 'add,replace' ) ),
					array( 'id' => 'el_progress', 'type' => 'button_set', 'title' => __( 'Reading progress bar', 'prowp-farms' ), 'options' => $io, 'default' => 'inherit' ),
					array( 'id' => 'el_toc', 'type' => 'button_set', 'title' => __( 'Table of contents', 'prowp-farms' ), 'options' => $io, 'default' => 'inherit' ),
					array( 'id' => 'el_mcta', 'type' => 'button_set', 'title' => __( 'Phone bottom bar (WhatsApp / order)', 'prowp-farms' ), 'options' => $io, 'default' => 'inherit' ),
				),
			)
		);
	}
}
