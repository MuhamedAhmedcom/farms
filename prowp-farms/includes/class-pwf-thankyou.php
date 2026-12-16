<?php
/**
 * Thank You (order-received) page: content width and WhatsApp confirmation block.
 *
 * @package ProWP_Farms
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'PWF_TESTING' ) ) {
	exit;
}

/**
 * Thank You layout and the optional WhatsApp order block.
 */
class PWF_Thankyou {

	const HANDLE           = 'pwf-thankyou';
	const SET_MAX          = 'ty_content_max';
	const SET_WA           = 'ty_wa_enabled';
	const SET_TITLE        = 'ty_wa_title';
	const SET_TEXT         = 'ty_wa_text';
	const SET_BUTTON       = 'ty_wa_button';
	const SET_TEMPLATE     = 'ty_wa_template';
	const SET_ANIM         = 'ty_wa_btn_anim';
	const DEFAULT_MAX      = '900px';
	const DEFAULT_ANIM     = 'both';
	const WA_URL_MAX       = 4096;
	const PHONE_MQ         = 781;
	const TAP_PX           = 48;
	const COLOR_PRE        = 'ty_wa_c_';
	const SCOPE            = 'body.woocommerce-order-received';

	/**
	 * Default WhatsApp block colours (text 4.5:1, border 3:1).
	 *
	 * @var array<string,array{light:string,dark:string,on:string,ratio:float}>
	 */
	const COLOR_ROLES = array(
		'bg'       => array( 'light' => '#f3f6f2', 'dark' => '#0b261d', 'on' => '', 'ratio' => 0 ),
		'text'     => array( 'light' => '#1a211c', 'dark' => '#f5f1e8', 'on' => 'bg', 'ratio' => 4.5 ),
		'btn_bg'          => array( 'light' => '#015d46', 'dark' => '#0b5c3a', 'on' => '', 'ratio' => 0 ),
		'btn_grad_start'  => array( 'light' => '#015d46', 'dark' => '#0b5c3a', 'on' => '', 'ratio' => 0 ),
		'btn_grad_end'    => array( 'light' => '#0a4d2e', 'dark' => '#083d28', 'on' => '', 'ratio' => 0 ),
		'btn_text'        => array( 'light' => '#ffffff', 'dark' => '#ffffff', 'on' => 'btn_grad_start', 'ratio' => 4.5 ),
		'border'          => array( 'light' => '#5c665f', 'dark' => '#8aa090', 'on' => 'bg', 'ratio' => 3.0 ),
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 99 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render' ), 5, 1 );
	}

	/**
	 * CSF fields for the Thank You section.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function csf_fields() {
		$color = static function ( $role, $title, $desc ) {
			$id = self::COLOR_PRE . $role;
			if ( class_exists( 'PWF_Brand_Colors' ) && method_exists( 'PWF_Brand_Colors', 'field' ) ) {
				return PWF_Brand_Colors::field( $id, $title, $desc );
			}
			return array(
				'id'    => $id,
				'type'  => 'text',
				'title' => $title,
				'desc'  => $desc,
			);
		};

		return array(
			array(
				'type'    => 'subheading',
				'content' => __( 'عرض صفحة الشكر', 'prowp-farms' ),
			),
			array(
				'type'    => 'notice',
				'style'   => 'info',
				'content' => __( 'موديول Divi «Checkout Payment Info» في قالب Theme Builder لصفحة الشكر (الكلاس et_pb_wc_checkout_payment_info_0_tb_body) هو اللي بيحدّد عرض تفاصيل الطلب. لو فيه min-width كبير (زي 80rem) الموبايل هيعمل سكرول أفقي. غيّر العرض من هنا، أو من Sizing / Advanced → Custom CSS في نفس الموديول.', 'prowp-farms' ),
			),
			array(
				'id'      => self::SET_MAX,
				'type'    => 'text',
				'title'   => __( 'أقصى عرض للمحتوى', 'prowp-farms' ),
				'desc'    => __( 'رقم مع وحدة px أو rem أو %. الافتراضي 900px. يتطبّق كـ width: min(100%, القيمة) مع توسيط. على الشاشات الصغيرة بيتشال أي min-width إجباري.', 'prowp-farms' ),
				'default' => self::DEFAULT_MAX,
				'sanitize'=> array( __CLASS__, 'sanitize_max_width' ),
			),
			array(
				'type'    => 'subheading',
				'content' => __( 'تأكيد الطلب على واتساب', 'prowp-farms' ),
			),
			array(
				'id'      => self::SET_WA,
				'type'    => 'switcher',
				'title'   => __( 'إظهار بلوك واتساب بعد إتمام الطلب', 'prowp-farms' ),
				'desc'    => __( 'يظهر فقط لطلب صحيح ومفتاح الطلب مطابق. الرقم من بيانات التواصل. الزر بيفتح واتساب؛ مفيش إرسال تلقائي.', 'prowp-farms' ),
				'default' => true,
			),
			array(
				'id'      => self::SET_TITLE,
				'type'    => 'text',
				'title'   => __( 'عنوان البلوك', 'prowp-farms' ),
				'default' => 'أكّد طلبك على واتساب',
			),
			array(
				'id'      => self::SET_TEXT,
				'type'    => 'textarea',
				'title'   => __( 'نص البلوك', 'prowp-farms' ),
				'default' => 'اضغط الزر لإرسال تفاصيل الطلب للمحل على واتساب. الرسالة مش هتتبعت غير لما تضغط.',
			),
			array(
				'id'      => self::SET_BUTTON,
				'type'    => 'text',
				'title'   => __( 'نص الزر', 'prowp-farms' ),
				'default' => 'تأكيد الطلب عبر واتساب',
			),
			array(
				'id'      => self::SET_TEMPLATE,
				'type'    => 'textarea',
				'title'   => __( 'قالب رسالة واتساب', 'prowp-farms' ),
				'desc'    => __( 'المساحات: {order_number} {name} {phone} {city} {address} {items} {delivery_date} {fees} {total} {payment}', 'prowp-farms' ),
				'default' => self::default_template(),
			),
			array(
				'id'      => self::SET_ANIM,
				'type'    => 'select',
				'title'   => __( 'حركة زر واتساب', 'prowp-farms' ),
				'desc'    => __( 'بدون حركة، لمعان خفيف، نطة هادية، أو الاتنين. بتتقفل لو الزائر مفعّل تقليل الحركة في النظام.', 'prowp-farms' ),
				'options' => array(
					'none'   => __( 'بدون حركة', 'prowp-farms' ),
					'shine'  => __( 'لمعان', 'prowp-farms' ),
					'bounce' => __( 'نطة', 'prowp-farms' ),
					'both'   => __( 'لمعان ونطة', 'prowp-farms' ),
				),
				'default' => self::DEFAULT_ANIM,
			),
			$color( 'bg', __( 'خلفية البلوك', 'prowp-farms' ), __( 'لون خلفية بلوك واتساب.', 'prowp-farms' ) ),
			$color( 'text', __( 'لون النص', 'prowp-farms' ), __( 'لازم تباينه 4.5:1 على الخلفية.', 'prowp-farms' ) ),
			$color( 'btn_bg', __( 'خلفية الزر', 'prowp-farms' ), __( 'احتياطي لو التدرج مش متاح. النص على الزر لازم 4.5:1.', 'prowp-farms' ) ),
			$color( 'btn_grad_start', __( 'بداية تدرج الزر', 'prowp-farms' ), __( 'أخضر واتساب غامق. الأبيض لازم 4.5:1 على بداية التدرج.', 'prowp-farms' ) ),
			$color( 'btn_grad_end', __( 'نهاية تدرج الزر', 'prowp-farms' ), __( 'أخضر واتساب غامق. الأبيض لازم 4.5:1 على نهاية التدرج.', 'prowp-farms' ) ),
			$color( 'btn_text', __( 'لون نص الزر', 'prowp-farms' ), __( 'الافتراضي أبيض، ويتصحّح لو التباين على أي نقطة في التدرج أقل من 4.5:1.', 'prowp-farms' ) ),
			$color( 'border', __( 'لون الحدود', 'prowp-farms' ), __( 'تباين 3:1 على الخلفية.', 'prowp-farms' ) ),
		);
	}

	/**
	 * Default Arabic WhatsApp message template.
	 *
	 * @return string
	 */
	public static function default_template() {
		//return this into each line 
		return "طلب جديد رقم {order_number}\nالاسم: {name}\nالموبايل: {phone}\nالمحافظة/المدينة: {city}\nالعنوان: {address}\nالطلبات:\n{items}\nموعد التسليم: {delivery_date}\nرسوم التوصيل: {fees}\nالإجمالي: {total}\nطريقة الدفع: {payment}";
	}

	/**
	 * Sanitize a CSS max-width value (number + px|rem|%).
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_max_width( $value ) {
		$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( ! preg_match( '/^(\d{1,4}(?:\.\d{1,2})?)\s*(px|rem|%)$/i', $raw, $m ) ) {
			return self::DEFAULT_MAX;
		}
		$n = (float) $m[1];
		$u = strtolower( $m[2] );
		if ( 'px' === $u && ( $n < 240 || $n > 1400 ) ) {
			return self::DEFAULT_MAX;
		}
		if ( 'rem' === $u && ( $n < 16 || $n >= 80 ) ) {
			return self::DEFAULT_MAX;
		}
		if ( '%' === $u && ( $n < 40 || $n > 100 ) ) {
			return self::DEFAULT_MAX;
		}
		$num = ( fmod( $n, 1.0 ) < 0.001 ) ? (string) (int) $n : rtrim( rtrim( sprintf( '%.2f', $n ), '0' ), '.' );
		return $num . $u;
	}

	/**
	 * Stored content max width.
	 *
	 * @return string
	 */
	public static function max_width() {
		return self::sanitize_max_width( PWF_Options::get_string( self::SET_MAX, self::DEFAULT_MAX ) );
	}

	/**
	 * Whether the WhatsApp block is on (default on).
	 *
	 * @return bool
	 */
	public static function wa_enabled() {
		return PWF_Options::get_bool( self::SET_WA, true );
	}

	/**
	 * Attention animation: none|shine|bounce|both.
	 *
	 * @return string
	 */
	public static function anim_mode() {
		$raw = strtolower( PWF_Options::get_string( self::SET_ANIM, self::DEFAULT_ANIM ) );
		return in_array( $raw, array( 'none', 'shine', 'bounce', 'both' ), true ) ? $raw : self::DEFAULT_ANIM;
	}

	/**
	 * Prefix selectors so Thank You CSS cannot leak onto Checkout.
	 *
	 * @param string|array<int,string> $selectors Selectors.
	 * @return string
	 */
	private static function scoped( $selectors ) {
		$out = array();
		foreach ( (array) $selectors as $sel ) {
			$sel = trim( (string) $sel );
			if ( '' === $sel ) {
				continue;
			}
			if ( false !== strpos( $sel, 'woocommerce-order-received' ) ) {
				$out[] = $sel;
				continue;
			}
			if ( 0 === strpos( $sel, 'html' ) ) {
				$out[] = preg_replace( '/^(html[^\s]*)(\s+)/', '$1 ' . self::SCOPE . ' ', $sel, 1 );
				continue;
			}
			$out[] = self::SCOPE . ' ' . $sel;
		}
		return implode( ',', $out );
	}

	/**
	 * CSS that caps Thank You content and centres it in the Divi row.
	 *
	 * @return string
	 */
	public static function width_css() {
		$max = self::max_width();
		$mq  = (int) self::PHONE_MQ;
		$box = 'box-sizing:border-box;width:min(100%,' . $max . ');max-width:min(100%,' . $max . ');margin-inline:auto';
		$css = self::scoped(
			array(
				'.et_pb_wc_checkout_payment_info',
				'.et_pb_wc_checkout_payment_info_0_tb_body',
				'.woocommerce-order',
			)
		) . '{' . $box . '}';
		$css .= self::scoped( '.et_pb_row:has(.et_pb_wc_checkout_payment_info)' ) . '{display:flex;flex-wrap:wrap;justify-content:center;align-items:stretch}';
		$css .= self::scoped( '.et_pb_row:has(.et_pb_wc_checkout_payment_info)>.et_pb_column:has(.et_pb_wc_checkout_payment_info)' ) . '{box-sizing:border-box;float:none;width:min(100%,' . $max . ');max-width:min(100%,' . $max . ');flex:0 1 min(100%,' . $max . ');margin-inline:auto;min-width:0}';
		$css .= self::scoped( '.et_pb_row:has(.et_pb_wc_checkout_payment_info)>.et_pb_column:not(:has(.et_pb_module))' ) . '{display:none}';
		$css .= self::scoped( '.woocommerce-order' ) . '{display:grid;gap:1.25rem;text-align:start}';
		$css .= self::scoped( array( 'ul.woocommerce-order-overview', 'ul.woocommerce-thankyou-order-details', 'ul.order_details' ) ) . '{display:flex;flex-wrap:wrap;gap:0.75rem 1.5rem;justify-content:flex-start;list-style:none;margin:0;padding:0;width:100%;max-width:100%;text-align:start}';
		$css .= self::scoped( array( '.woocommerce-order-details', '.woocommerce-customer-details' ) ) . '{width:100%;max-width:100%;margin-inline:auto;text-align:start}';
		$css .= self::scoped( array( 'table.shop_table', '.woocommerce-table' ) ) . '{width:100%;max-width:100%;margin-inline:auto;border-collapse:collapse}';
		$css .= self::scoped( array( 'table.shop_table th', 'table.shop_table td' ) ) . '{text-align:start}';
		$css .= self::scoped( array( 'table.shop_table td.product-name', 'table.shop_table th.product-name', 'table.shop_table tfoot th' ) ) . '{width:68%;overflow-wrap:anywhere;word-break:normal}';
		$css .= self::scoped( array( 'table.shop_table td.product-total', 'table.shop_table th.product-total', 'table.shop_table tfoot td' ) ) . '{width:32%;white-space:nowrap}';
		$css .= self::scoped( array( 'table.shop_table .wc-item-meta', 'table.shop_table .wc-item-meta li' ) ) . '{display:block;margin:0;padding:0;list-style:none}';
		$css .= '@media (max-width:' . $mq . 'px){';
		$css .= self::scoped(
			array(
				'.et_pb_wc_checkout_payment_info_0_tb_body',
				'.et_pb_wc_checkout_payment_info.et_pb_module',
				'.et_pb_wc_checkout_payment_info',
			)
		) . '{min-width:0!important;max-width:100%}';
		$css .= self::scoped( array( 'ul.woocommerce-order-overview', 'ul.woocommerce-thankyou-order-details', 'ul.order_details' ) ) . '{display:grid;gap:0.55rem}';
		$css .= self::scoped( array( 'table.shop_table', 'table.shop_table thead', 'table.shop_table tbody', 'table.shop_table tfoot', '.woocommerce-table' ) ) . '{display:block;width:100%;max-width:100%;overflow-x:auto}';
		$css .= self::scoped( 'table.shop_table thead' ) . '{display:none}';
		$css .= self::scoped( array( 'table.shop_table tr', 'table.shop_table th', 'table.shop_table td' ) ) . '{display:block;width:100%;min-width:0;text-align:start}';
		$css .= self::scoped( array( 'table.shop_table .wc-item-meta', 'table.shop_table .wc-item-meta p' ) ) . '{display:inline;margin:0;overflow-wrap:normal;word-break:normal}';
		$css .= '}';
		return $css;
	}

	/**
	 * Contrast-safe block colours for a scheme.
	 *
	 * @param string $scheme light|dark.
	 * @return array<string,string>
	 */
	public static function block_colors( $scheme = 'light' ) {
		$scheme  = ( 'dark' === $scheme ) ? 'dark' : 'light';
		$out     = array();
		$surface = array();
		foreach ( self::COLOR_ROLES as $role => $meta ) {
			$fallback = $meta[ $scheme ];
			$hex      = $fallback;
			if ( class_exists( 'PWF_Brand_Colors' ) && method_exists( 'PWF_Brand_Colors', 'resolved_hex' ) ) {
				$hex = PWF_Brand_Colors::resolved_hex( self::COLOR_PRE . $role, $fallback );
			}
			$surface[ $role ] = $hex;
		}
		foreach ( self::COLOR_ROLES as $role => $meta ) {
			$hex = $surface[ $role ];
			if ( $meta['ratio'] > 0 && '' !== $meta['on'] && isset( $surface[ $meta['on'] ] ) && class_exists( 'PWF_Brand_Colors' ) ) {
				$hex = PWF_Brand_Colors::ensure_contrast( $hex, $surface[ $meta['on'] ], $meta['ratio'] );
			}
			$out[ $role ] = $hex;
		}
		if ( class_exists( 'PWF_Brand_Colors' ) && isset( $out['btn_text'], $out['btn_grad_start'], $out['btn_grad_end'] ) ) {
			$out['btn_grad_start'] = self::ensure_stop_for_text( $out['btn_grad_start'], $out['btn_text'], 4.5 );
			$out['btn_grad_end']   = self::ensure_stop_for_text( $out['btn_grad_end'], $out['btn_text'], 4.5 );
			$out['btn_text']       = PWF_Brand_Colors::ensure_contrast( $out['btn_text'], $out['btn_grad_start'], 4.5 );
			$out['btn_text']       = PWF_Brand_Colors::ensure_contrast( $out['btn_text'], $out['btn_grad_end'], 4.5 );
			if ( isset( $out['btn_bg'] ) ) {
				$out['btn_bg'] = self::ensure_stop_for_text( $out['btn_bg'], $out['btn_text'], 4.5 );
			}
		}
		return $out;
	}

	/**
	 * Darken or lighten a gradient stop until $text meets $min contrast on it.
	 *
	 * @param string $stop Hex surface.
	 * @param string $text Hex text.
	 * @param float  $min  Ratio.
	 * @return string
	 */
	private static function ensure_stop_for_text( $stop, $text, $min = 4.5 ) {
		if ( ! class_exists( 'PWF_Brand_Colors' ) ) {
			return $stop;
		}
		if ( PWF_Brand_Colors::contrast( $text, $stop ) >= $min ) {
			return $stop;
		}
		$toward = ( PWF_Brand_Colors::contrast( $text, '#000000' ) >= PWF_Brand_Colors::contrast( $text, '#ffffff' ) ) ? '#000000' : '#ffffff';
		$best   = $toward;
		$lo     = 0.0;
		$hi     = 1.0;
		for ( $i = 0; $i < 14; $i++ ) {
			$mid  = ( $lo + $hi ) / 2;
			$cand = PWF_Brand_Colors::mix( $toward, $stop, $mid );
			if ( PWF_Brand_Colors::contrast( $text, $cand ) >= $min ) {
				$best = $cand;
				$hi   = $mid;
			} else {
				$lo = $mid;
			}
		}
		return $best;
	}

	/**
	 * Structural + colour CSS for the WhatsApp block.
	 *
	 * @return string
	 */
	public static function block_css() {
		$light = self::block_colors( 'light' );
		$dark  = self::block_colors( 'dark' );
		$tap   = (int) self::TAP_PX;
		$vars  = '--pwf-ty-wa-bg:' . $light['bg'] . ';--pwf-ty-wa-text:' . $light['text'] . ';--pwf-ty-wa-btn-bg:' . $light['btn_bg'] . ';--pwf-ty-wa-btn-text:' . $light['btn_text'] . ';--pwf-ty-wa-border:' . $light['border'] . ';--pwf-ty-wa-grad-start:' . $light['btn_grad_start'] . ';--pwf-ty-wa-grad-end:' . $light['btn_grad_end'];
		$dark_d = '--pwf-ty-wa-bg:' . $dark['bg'] . ';--pwf-ty-wa-text:' . $dark['text'] . ';--pwf-ty-wa-btn-bg:' . $dark['btn_bg'] . ';--pwf-ty-wa-btn-text:' . $dark['btn_text'] . ';--pwf-ty-wa-border:' . $dark['border'] . ';--pwf-ty-wa-grad-start:' . $dark['btn_grad_start'] . ';--pwf-ty-wa-grad-end:' . $dark['btn_grad_end'];
		$css    = self::scoped( '.pwf-ty-wa' ) . '{box-sizing:border-box;display:grid;gap:0.75rem;width:min(100%,' . self::max_width() . ');max-width:100%;margin-block:1rem;margin-inline:auto;padding:1.1rem 1.15rem;border:1px solid var(--pwf-ty-wa-border,' . $light['border'] . ');border-radius:0.75rem;background:var(--pwf-ty-wa-bg,' . $light['bg'] . ');color:var(--pwf-ty-wa-text,' . $light['text'] . ');text-align:start;' . $vars . '}';
		$css   .= self::scoped( '.pwf-ty-wa *' ) . '{box-sizing:border-box}';
		$css   .= self::scoped( '.pwf-ty-wa__title' ) . '{margin:0;font-size:clamp(1.15rem,2.4vw,1.45rem);font-weight:800;line-height:1.3;color:inherit}';
		$css   .= self::scoped( '.pwf-ty-wa__text' ) . '{margin:0;font-size:0.95rem;line-height:1.5;color:inherit}';
		$css   .= self::scoped( '.pwf-ty-wa__btn' ) . '{position:relative;isolation:isolate;overflow:hidden;display:inline-flex;align-items:center;justify-content:center;gap:0.55rem;min-block-size:' . $tap . 'px;min-height:' . $tap . 'px;padding:0.7rem 1.15rem;border:0;border-radius:0.55rem;background-color:var(--pwf-ty-wa-grad-start,' . $light['btn_grad_start'] . ');background-image:linear-gradient(135deg,var(--pwf-ty-wa-grad-start,' . $light['btn_grad_start'] . '),var(--pwf-ty-wa-grad-end,' . $light['btn_grad_end'] . '));color:var(--pwf-ty-wa-btn-text,' . $light['btn_text'] . ');font:inherit;font-weight:800;text-decoration:none;text-align:center}';
		$css   .= self::scoped( '.pwf-ty-wa__icon' ) . '{flex:0 0 auto;inline-size:1.25em;block-size:1.25em;fill:currentColor}';
		$css   .= self::scoped( '.pwf-ty-wa__btn:focus-visible' ) . '{overflow:visible;outline:3px solid var(--pwf-ty-wa-border,' . $light['border'] . ');outline-offset:3px}';
		$css   .= self::scoped( array( '.pwf-ty-wa__btn--shine::after', '.pwf-ty-wa__btn--both::after' ) ) . '{content:"";position:absolute;inset-block:0;inline-size:38%;pointer-events:none;z-index:1;background:linear-gradient(to left,transparent,rgba(255,255,255,.3),transparent);transform:translateX(-140%);opacity:0;animation:pwf-ty-wa-shine 5.5s ease-in-out infinite}';
		$css   .= self::scoped( array( '.pwf-ty-wa[dir="rtl"] .pwf-ty-wa__btn--shine::after', '.pwf-ty-wa[dir="rtl"] .pwf-ty-wa__btn--both::after' ) ) . '{animation-name:pwf-ty-wa-shine-rtl}';
		$css   .= self::scoped( array( '.pwf-ty-wa__btn--bounce', '.pwf-ty-wa__btn--both' ) ) . '{animation:pwf-ty-wa-bounce 5.5s ease-in-out infinite}';
		$css   .= self::scoped( 'html[data-pwf-theme="dark"] .pwf-ty-wa' ) . '{' . $dark_d . '}';
		$css   .= '@media (prefers-color-scheme:dark){' . self::scoped( 'html:not([data-pwf-theme="light"]) .pwf-ty-wa' ) . '{' . $dark_d . '}}';
		$css   .= '@media (prefers-reduced-motion:reduce){' . self::scoped( array( '.pwf-ty-wa__btn', '.pwf-ty-wa__btn::after' ) ) . '{animation:none!important}}';
		$css   .= '@keyframes pwf-ty-wa-shine{0%,65%{transform:translateX(-140%);opacity:0}72%{opacity:.9}88%,100%{transform:translateX(280%);opacity:0}}';
		$css   .= '@keyframes pwf-ty-wa-shine-rtl{0%,65%{transform:translateX(140%);opacity:0}72%{opacity:.9}88%,100%{transform:translateX(-280%);opacity:0}}';
		$css   .= '@keyframes pwf-ty-wa-bounce{0%,78%,100%{transform:translateY(0)}84%{transform:translateY(-5px)}91%{transform:translateY(0)}95%{transform:translateY(-2px)}}';
		return $css;
	}

	/**
	 * Whether the block should print for this order and key.
	 *
	 * @param mixed  $order Order object.
	 * @param string $key   Order key from the URL.
	 * @return bool
	 */
	public static function should_render( $order, $key = '' ) {
		if ( ! self::wa_enabled() ) {
			return false;
		}
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_order_key' ) || ! method_exists( $order, 'get_id' ) ) {
			return false;
		}
		if ( (int) $order->get_id() <= 0 ) {
			return false;
		}
		$expected = (string) $order->get_order_key();
		if ( '' === $expected ) {
			return false;
		}
		$given = is_string( $key ) ? $key : '';
		if ( '' === $given && isset( $_GET['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$given = sanitize_text_field( wp_unslash( (string) $_GET['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( ! hash_equals( $expected, (string) $given ) ) {
			return false;
		}
		return '' !== self::wa_number();
	}

	/**
	 * WhatsApp digits from contact settings.
	 *
	 * @return string
	 */
	public static function wa_number() {
		$raw = '';
		if ( class_exists( 'PWF_Contact' ) && method_exists( 'PWF_Contact', 'get' ) ) {
			$raw = (string) PWF_Contact::get( 'whatsapp' );
			if ( method_exists( 'PWF_Contact', 'digits' ) ) {
				return (string) PWF_Contact::digits( $raw );
			}
		}
		return preg_replace( '/\D+/', '', $raw );
	}

	/**
	 * Build a replaceable payload from an order object.
	 *
	 * @param object $order Order.
	 * @return array<string,string>
	 */
	public static function payload_from_order( $order ) {
		$empty = array(
			'order_number'  => '',
			'name'          => '',
			'phone'         => '',
			'city'          => '',
			'address'       => '',
			'items'         => '',
			'details'       => '',
			'delivery_date' => '',
			'fees'          => '',
			'total'         => '',
			'payment'       => '',
			'email'         => '',
			'customer_note' => '',
			'company'       => '',
			'number'        => self::wa_number(),
			'key'           => method_exists( $order, 'get_order_key' ) ? (string) $order->get_order_key() : '',
		);
		if ( ! is_object( $order ) ) {
			return $empty;
		}
		$empty['order_number'] = method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order->get_id();
		if ( method_exists( $order, 'get_formatted_billing_full_name' ) ) {
			$empty['name'] = trim( (string) $order->get_formatted_billing_full_name() );
		}
		if ( method_exists( $order, 'get_billing_phone' ) ) {
			$empty['phone'] = (string) $order->get_billing_phone();
		}
		if ( method_exists( $order, 'get_billing_email' ) ) {
			$empty['email'] = trim( (string) $order->get_billing_email() );
		}
		if ( method_exists( $order, 'get_billing_company' ) ) {
			$empty['company'] = trim( (string) $order->get_billing_company() );
		}
		if ( method_exists( $order, 'get_customer_note' ) ) {
			$empty['customer_note'] = trim( (string) $order->get_customer_note() );
		}
		$city  = method_exists( $order, 'get_billing_city' ) ? trim( (string) $order->get_billing_city() ) : '';
		$state = method_exists( $order, 'get_billing_state' ) ? trim( (string) $order->get_billing_state() ) : '';
		if ( '' !== $state && ! preg_match( '/^[A-Z0-9_-]{2,12}$/', $state ) && $state !== $city ) {
			$empty['city'] = trim( $state . ( '' !== $city ? ' — ' . $city : '' ) );
		} else {
			$empty['city'] = $city;
		}
		$address = method_exists( $order, 'get_billing_address_1' ) ? trim( (string) $order->get_billing_address_1() ) : '';
		if ( method_exists( $order, 'get_billing_address_2' ) ) {
			$line2 = trim( (string) $order->get_billing_address_2() );
			if ( '' !== $line2 && false === strpos( $address, $line2 ) ) {
				$address = trim( $address . "\n" . $line2 );
			}
		}
		$empty['address'] = $address;
		if ( method_exists( $order, 'get_shipping_to_display' ) ) {
			$empty['fees'] = html_entity_decode(
    wp_strip_all_tags( (string) $order->get_shipping_to_display() ),
    ENT_QUOTES | ENT_HTML5,
    'UTF-8'
);
		}
		if ( method_exists( $order, 'get_formatted_order_total' ) ) {
			$empty['total'] = html_entity_decode(
    wp_strip_all_tags( (string) $order->get_formatted_order_total() ),
    ENT_QUOTES | ENT_HTML5,
    'UTF-8'
);
		}
		if ( method_exists( $order, 'get_payment_method_title' ) ) {
			$empty['payment'] = (string) $order->get_payment_method_title();
		}

		$lines        = array();
		$date         = '';
		$detail_lines = array();
		$items = method_exists( $order, 'get_items' ) ? $order->get_items() : array();
		foreach ( $items as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}
			$name = method_exists( $item, 'get_name' ) ? trim( wp_strip_all_tags( (string) $item->get_name() ) ) : '';
			$qty  = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1;
			if ( '' === $name ) {
				continue;
			}
			$bits = array( $name . ( $qty > 1 ? ' × ' . $qty : '' ) );
			$rows = array();
			if ( class_exists( 'PWF_Order_Display' ) && method_exists( 'PWF_Order_Display', 'rows_for_item' ) ) {
				$rows = PWF_Order_Display::rows_for_item( $item );
			}
			foreach ( $rows as $row ) {
				$label = isset( $row['label'] ) ? (string) $row['label'] : '';
				$value = isset( $row['value'] ) ? (string) $row['value'] : '';
				$key   = isset( $row['key'] ) ? (string) $row['key'] : '';
				if ( '' === $value ) {
					continue;
				}
				if ( in_array( $key, array( 'delivery_date', 'delivery', 'date' ), true ) || false !== strpos( $label, 'موعد' ) ) {
					if ( '' === $date ) {
						$date = $value;
					}
					continue;
				}
				$piece = ( '' !== $label ? $label . ': ' : '' ) . $value;
				if ( self::is_free_text_row( $key ) ) {
					$detail_lines[] = $piece;
				}
				$bits[] = $piece;
			}
			$lines[] = '- ' . implode( ' — ', $bits );
		}
		$empty['items']         = implode( "\n", $lines );
		$empty['delivery_date'] = $date;
		$empty['details']       = implode( "\n", $detail_lines );
		return $empty;
	}

	/**
	 * Fill the template from a payload.
	 *
	 * @param array<string,string> $payload Payload.
	 * @return string
	 */
	
public static function message_from_payload( array $payload ) {

    $tpl = PWF_Options::get_string(
        self::SET_TEMPLATE,
        self::default_template()
    );

    if ( '' === $tpl ) {
        $tpl = self::default_template();
    }

    $map = array(
        '{order_number}'  => $payload['order_number'] ?? '',
        '{name}'          => $payload['name'] ?? '',
        '{phone}'         => $payload['phone'] ?? '',
        '{city}'          => $payload['city'] ?? '',
        '{address}'       => $payload['address'] ?? '',
        '{items}'         => $payload['items'] ?? '',
        '{delivery_date}' => $payload['delivery_date'] ?? '',
        '{fees}'          => $payload['fees'] ?? '',
        '{total}'         => $payload['total'] ?? '',
        '{payment}'       => $payload['payment'] ?? '',
    );

    $map = array_map(
        static function ( $value ) {
            return html_entity_decode(
                (string) $value,
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
        },
        $map
    );

    $msg = strtr( $tpl, $map );

    // Normalize all line endings.
    $msg = str_replace(
        array( "\r\n", "\r" ),
        "\n",
        $msg
    );

    // Remove unwanted spaces before line breaks.
    $msg = preg_replace( "/[ \t]+\n/u", "\n", $msg );

    // Avoid excessive empty lines.
    $msg = preg_replace( "/\n{3,}/u", "\n\n", $msg );

	$msg = str_replace(
    "\xEF\xBF\xBD",
    '',
    $msg);

	$msg = self::append_extra_fields( $msg, $payload );

    return trim( $msg );
}


	/**
	 * wa.me URL, trimmed to stay under WA_URL_MAX.
	 *
	 * @param array<string,string> $payload Payload.
	 * @return string
	 */
	public static function wa_url_from_payload( array $payload ) {
		$number = isset( $payload['number'] ) ? (string) $payload['number'] : self::wa_number();
		if ( class_exists( 'PWF_Contact' ) && method_exists( 'PWF_Contact', 'digits' ) ) {
			$number = (string) PWF_Contact::digits( $number );
		} else {
			$number = preg_replace( '/\D+/', '', $number );
		}
		if ( '' === $number ) {
			return '';
		}
		$msg = self::message_from_payload( $payload );
		$url = self::build_wa_url( $number, $msg );
		if ( strlen( $url ) <= self::WA_URL_MAX ) {
			return $url;
		}
		$short          = $payload;
		$short['items'] = self::short_items(
			isset( $payload['items'] ) ? (string) $payload['items'] : '',
			isset( $payload['details'] ) ? (string) $payload['details'] : ''
		);
		$msg = self::message_from_payload( $short );
		$url = self::build_wa_url( $number, $msg );
		if ( strlen( $url ) <= self::WA_URL_MAX ) {
			return $url;
		}
		return self::fit_message( $number, $msg );
	}

	/**
	 * Block HTML (never auto-opens).
	 *
	 * @param array<string,string> $payload Payload.
	 * @return string
	 */
	public static function render_html( array $payload ) {
		$url = self::wa_url_from_payload( $payload );
		if ( '' === $url ) {
			return '';
		}
		$title  = PWF_Options::get_string( self::SET_TITLE, 'أكّد طلبك على واتساب' );
		$text   = PWF_Options::get_string( self::SET_TEXT, 'اضغط الزر لإرسال تفاصيل الطلب للمحل على واتساب. الرسالة مش هتتبعت غير لما تضغط.' );
		$button = PWF_Options::get_string( self::SET_BUTTON, 'تأكيد الطلب عبر واتساب' );
		$anim   = self::anim_mode();
		$class  = 'pwf-ty-wa__btn';
		if ( 'none' !== $anim ) {
			$class .= ' pwf-ty-wa__btn--' . $anim;
		}
		$html  = '<aside class="pwf-ty-wa" dir="rtl">';
		$html .= '<h2 class="pwf-ty-wa__title">' . esc_html( $title ) . '</h2>';
		$html .= '<p class="pwf-ty-wa__text">' . esc_html( $text ) . '</p>';
$html .= '<a class="' . esc_attr( $class ) . '" href="' . esc_attr( $url ) . '" target="_blank" rel="noopener noreferrer">' . self::wa_icon_svg() . esc_html( $button ) . '</a>';
		$html .= '</aside>';
		return $html;
	}

	/**
	 * Decorative WhatsApp mark (hidden from AT).
	 *
	 * @return string
	 */
	public static function wa_icon_svg() {
		return '<svg class="pwf-ty-wa__icon" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91C21.95 6.45 17.5 2 12.04 2zm5.72 14.13c-.24.68-1.19 1.24-1.96 1.4-.52.11-1.19.2-3.47-.75-2.92-1.21-4.81-4.17-4.96-4.37-.14-.19-1.18-1.57-1.18-3 0-1.42.74-2.11 1.01-2.4.24-.28.54-.35.73-.35h.52c.17 0 .4-.06.62.48.24.61.83 2.1.91 2.26.07.15.12.33.02.53-.1.2-.14.32-.29.5-.14.17-.3.39-.43.52-.14.15-.29.31-.13.61.17.3.76 1.25 1.63 2.03 1.12 1 2.06 1.31 2.36 1.45.29.14.46.12.63-.08.17-.19.74-.87.94-1.16.2-.3.4-.25.66-.15.27.1 1.71.81 2 .95.3.15.5.22.57.34.08.13.08.73-.16 1.41z"/></svg>';
	}

	/**
	 * Print the block on the Thank You hook.
	 *
	 * @param mixed $order_id Order id.
	 * @return void
	 */
	public static function render( $order_id ) {
		$order_id = absint( $order_id );
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! self::should_render( $order ) ) {
			return;
		}
		echo self::render_html( self::payload_from_order( $order ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_html().
	}

	/**
	 * Enqueue width + block CSS on the order-received page (and keep width CSS available in tests).
	 *
	 * @return void
	 */
	public static function enqueue() {
		$on_ty = ( function_exists( 'is_order_received_page' ) && is_order_received_page() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) );
		if ( ! $on_ty ) {
			return;
		}
		$css = self::width_css() . ( self::wa_enabled() ? self::block_css() : '' );
		if ( '' === $css ) {
			return;
		}
		wp_register_style( self::HANDLE, false, array(), defined( 'PWF_VERSION' ) ? PWF_VERSION : '1.5.91' );
		wp_enqueue_style( self::HANDLE );
		wp_add_inline_style( self::HANDLE, $css );
	}

	/**
	 * @param string $number Digits.
	 * @param string $message Message.
	 * @return string
	 */
	private static function build_wa_url( $number, $message ) {
		$url = 'https://wa.me/' . $number;
		if ( '' !== $message ) {
			$url .= '?text=' . rawurlencode( $message );
		}
		return $url;
	}

	/**
	 * Short item block: product names, then free-text rows (custom cuts, notes).
	 *
	 * @param string $items   Item block.
	 * @param string $details Free-text rows, one per line.
	 * @return string
	 */
	private static function short_items( $items, $details = '' ) {
		$out = array();
		foreach ( preg_split( '/\n+/', (string) $items ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = preg_split( '/\s—\s/u', $line, 2 );
			$out[] = is_array( $parts ) ? $parts[0] : $line;
		}
		$details = trim( (string) $details );
		if ( '' !== $details ) {
			$out[] = $details;
		}
		return implode( "\n", $out );
	}

	/**
	 * Textarea and plain-text catalog rows, plus the known notes and custom-cut keys.
	 *
	 * @param string $key Choice row key.
	 * @return bool
	 */
	private static function is_free_text_row( $key ) {
		$key = (string) $key;
		if ( in_array( $key, array( 'notes', 'custom_cutting_option', 'packing_custom_note' ), true ) ) {
			return true;
		}
		if ( ! class_exists( 'PWF_Catalog' ) || ! method_exists( 'PWF_Catalog', 'fields' ) ) {
			return false;
		}
		$fields = PWF_Catalog::fields();
		if ( ! is_array( $fields ) ) {
			return false;
		}
		if ( isset( $fields[ $key ] ) && is_array( $fields[ $key ] ) ) {
			$type = isset( $fields[ $key ]['type'] ) ? (string) $fields[ $key ]['type'] : '';
			if ( in_array( $type, array( 'textarea', 'text' ), true ) ) {
				return true;
			}
		}
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$field_key = isset( $field['field_key'] ) ? (string) $field['field_key'] : '';
			$type      = isset( $field['type'] ) ? (string) $field['type'] : '';
			if ( $field_key === $key && in_array( $type, array( 'textarea', 'text' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checkout fields the saved template has no token for.
	 *
	 * @param string               $msg     Filled message.
	 * @param array<string,string> $payload Payload.
	 * @return string
	 */
	private static function append_extra_fields( $msg, array $payload ) {
		$lines = array();
		$pairs = array(
			'email'         => 'الإيميل',
			'customer_note' => 'ملاحظة الطلب',
			'company'       => 'الشركة',
		);
		foreach ( $pairs as $key => $label ) {
			$value = isset( $payload[ $key ] ) ? trim( (string) $payload[ $key ] ) : '';
			if ( '' === $value || false !== strpos( $msg, $value ) ) {
				continue;
			}
			$lines[] = $label . ': ' . $value;
		}
		if ( array() === $lines ) {
			return $msg;
		}
		return rtrim( (string) $msg ) . "\n" . implode( "\n", $lines );
	}

	/**
	 * Longest message prefix whose wa.me URL stays within WA_URL_MAX.
	 *
	 * @param string $number  Digits.
	 * @param string $message Message.
	 * @return string
	 */
	private static function fit_message( $number, $message ) {
		$message = (string) $message;
		$url     = self::build_wa_url( $number, $message );
		if ( strlen( $url ) <= self::WA_URL_MAX ) {
			return $url;
		}
		$lo   = 0;
		$hi   = strlen( $message );
		$best = 'https://wa.me/' . $number;
		while ( $lo <= $hi ) {
			$mid = (int) floor( ( $lo + $hi ) / 2 );
			$cut = self::utf8_prefix( $message, $mid );
			$try = self::build_wa_url( $number, $cut );
			if ( strlen( $try ) <= self::WA_URL_MAX ) {
				$best = $try;
				$next = strlen( $cut ) + 1;
				if ( $next <= $lo ) {
					break;
				}
				$lo = $next;
			} else {
				if ( $mid <= 0 ) {
					break;
				}
				$hi = $mid - 1;
			}
		}
		return $best;
	}

	/**
	 * UTF-8-safe prefix.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max bytes.
	 * @return string
	 */
	private static function utf8_prefix( $text, $max ) {
		$text = (string) $text;
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = substr( $text, 0, $max );
		return rtrim( $cut, "\x80..\xBF" );
	}
}
