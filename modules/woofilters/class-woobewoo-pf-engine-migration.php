<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Engine_Migration
 *
 * Moves filters from the classic 3.x storefront engine to the 4.0 engine, and back.
 *
 *  - analyze():    what a switch changes for one filter (classic-only settings with a non-default value, mapped or
 *                  dropped; custom CSS / JS to check; page-builder add-on grids on the site).
 *  - switchTo4():  snapshot the row (History + our own copy), write the mapped 4.0 keys, set the engine, log it.
 *  - revert():     put the snapshot back (4.1.3: kept until the filter is switched back, with no end date).
 *  - autoSwitch(): on update, switch the filters where nothing changes (no classic-only setting in use, no custom
 *                  code, no add-on grid plugin on the site). Logged; never silent.
 *  - notice():     on the plugin screens, a card per classic filter: Preview on 4.0 / Switch, with the exact list,
 *                  and Switch back on the migrated ones. 4.1.3: no end date, both engines stay; Classic mode keeps
 *                  the classic engine for the whole site (classicModeOn() / classicModeOff()). 4.1.3: one summary
 *                  line, the rest behind "Show details", dismissible per user (reopenLinks() in the Filters header).
 *
 * @version 4.0.0
 * @since   4.0.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Engine_Migration {

	const OPT_LOG   = 'wpf_engine_migration_log';
	const OPT_SNAP  = 'wpf_engine_migration_snap';
	const OPT_AUTO  = 'wpf_engine_autoswitch_done';
	const OPT_KEEP4 = 'wpf_engine_autoswitch_kept'; // 4.0.1: auto-switched filters the owner chose to keep on 4.0.
	const AJAX      = 'woobewoo_pf_engine_migration';
	// 4.1.3: per user, the engine notices dismissed (notice => what it listed then, see noticeSig()).
	const META_HIDDEN = 'wpf_engine_notices_hidden';
	// 4.1.3: the same option as WooBeWoo_PF_Frontend4::CLASSIC_MODE_OPTION (see the helpers below).
	const CLASSIC_MODE_OPTION = 'wpf_classic_mode';

	/*
	 * 4.1.3: the calls into WooBeWoo_PF_Frontend4 and WooBeWoo_PF_Index that are new in 4.1.3 go through these helpers.
	 * Right after an update, a host's PHP cache can still serve the 4.1.2 copy of those files for up to a minute; the
	 * helpers then give the 4.1.2 answer instead of a fatal error.
	 */

	/** Classic mode is on (no Classic mode before 4.1.3). */
	private static function f4ClassicMode() {
		return is_callable( array( 'WooBeWoo_PF_Frontend4', 'classic_mode' ) ) && WooBeWoo_PF_Frontend4::classic_mode();
	}

	/** The classic engine is offered on this site (every site before 4.1.3). */
	private static function f4ClassicAvailable() {
		return ! is_callable( array( 'WooBeWoo_PF_Frontend4', 'classic_available' ) ) || WooBeWoo_PF_Frontend4::classic_available();
	}

	/** Stored engine of a filter, 4 or legacy (engine_of() before 4.1.3). */
	private static function f4StoredEngine( $id, $settings ) {
		if ( is_callable( array( 'WooBeWoo_PF_Frontend4', 'stored_engine_of' ) ) ) {
			return WooBeWoo_PF_Frontend4::stored_engine_of( $id, $settings );
		}
		return WooBeWoo_PF_Frontend4::engine_of( $id, $settings );
	}

	/** Drop the queued 4.0 index jobs. */
	private static function unscheduleIndex() {
		if ( is_callable( array( 'WooBeWoo_PF_Index', 'unschedule_all' ) ) ) {
			WooBeWoo_PF_Index::unschedule_all();
		}
	}


	/** Plugins whose product grids the classic engine hooks and the 4.0 engine hooks through grids(); their presence makes a filter placed by shortcode / widget / builder not auto-switchable. */
	public static function addonPlugins() {
		return array(
			'essential-addons-for-elementor-lite/essential_adons_elementor.php' => 'Essential Addons for Elementor',
			'essential-addons-elementor/essential_adons_elementor.php'          => 'Essential Addons for Elementor Pro',
			'header-footer-elementor/header-footer-elementor.php'               => 'Ultimate Addons for Elementor',
			'ultimate-elementor/ultimate-elementor.php'                         => 'Ultimate Addons for Elementor Pro',
			'bdthemes-element-pack/bdthemes-element-pack.php'                   => 'Element Pack Pro',
			'bdthemes-element-pack-lite/bdthemes-element-pack-lite.php'         => 'Element Pack Lite',
			'jet-woo-builder/jet-woo-builder.php'                               => 'JetWooBuilder',
			'divi-plus/divi-plus.php'                                           => 'Divi Plus',
			'dynamic-content-for-elementor/dynamic-content-for-elementor.php'   => 'Dynamic Content for Elementor',
		);
	}

	public static function boot() {
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'reviewNotice' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'maybeAutoSwitch' ), 30 );
		add_action( 'init', array( __CLASS__, 'maybeClassicModeDefault' ), 30 );
	}

	/* ------------------------------------------------------------------ rules */

	/**
	 * Classic-only keys with a meaning on 4.0. Everything classicOnly that is not listed here is "drop" (the 4.0
	 * engine has no such switch: it is always on, always off, or the UI does not exist).
	 *
	 * map: the 4.0 key written from the classic value; fn: how the value converts.
	 */
	public static function rules() {
		return array(
			// Behaviour.
			'show_filtering_button'       => array( 'to' => 'auto_update_filter', 'fn' => 'not_button', 'always' => true, 'note' => __( 'Shoppers press a Filter button: 4.0 shows its Apply button', 'woo-product-filter' ) ),
			'filtering_button_word'       => array( 'to' => 'apply_button_word', 'fn' => 'text', 'note' => __( 'The Filter button text becomes the Apply button text', 'woo-product-filter' ) ),
			'checked_items_top'           => array( 'to' => 'checked_items_top', 'fn' => 'bool', 'always' => true, 'note' => __( 'Picked choices move to the top', 'woo-product-filter' ) ),
			'enable_overlay'              => array( 'to' => 'loading_overlay', 'fn' => 'bool', 'always' => true, 'note' => __( 'Dim the products while loading', 'woo-product-filter' ) ),
			'reset_all_filters'           => array( 'to' => null, 'note' => __( '4.0 has one Clear all per filter', 'woo-product-filter' ) ),
			'filter_null_disabled'        => array( 'to' => null, 'note' => __( '4.0 always greys out choices with no products (or hides them per block)', 'woo-product-filter' ) ),
			'filter_recount'              => array( 'to' => null, 'note' => __( '4.0 always updates the counts as shoppers pick', 'woo-product-filter' ) ),
			'filter_recount_price'        => array( 'to' => null, 'note' => __( '4.0 always updates the price range', 'woo-product-filter' ) ),
			'force_theme_templates'       => array( 'to' => null, 'note' => __( '4.0 always renders products through the theme templates', 'woo-product-filter' ) ),
			// 4.1.0: count_product_shop and sort_by_title are read by the 4.0 engine (settings-schema), so they are no longer listed.
			'columns_product_shop'        => array( 'to' => null, 'note' => __( 'Products per row keeps applying store wide', 'woo-product-filter' ) ),
			'redirect_page_url'           => array( 'to' => null, 'needs' => 'redirect_after_select', 'note' => __( '4.0 filters the page the shopper is on; it does not send them to another page', 'woo-product-filter' ) ),
			'product_list_selector'       => array( 'to' => 'product_container_selector', 'fn' => 'text', 'note' => __( 'Product list selector', 'woo-product-filter' ) ),
			'desctop_mobile_breakpoint_width' => array( 'to' => 'mobile_breakpoint', 'fn' => 'int', 'note' => __( 'Phone breakpoint', 'woo-product-filter' ) ),
			'filter_width'                => array( 'to' => 'side_width', 'fn' => 'int', 'note' => __( 'Filter width becomes the sidebar width', 'woo-product-filter' ) ),
			// Pro classic keys.
			'display_selected_params'     => array( 'to' => 'show_chips', 'fn' => 'bool', 'always' => true, 'note' => __( 'Picked values as chips', 'woo-product-filter' ) ),
			'selected_params_clear'       => array( 'to' => null, 'note' => __( '4.0 has the Clear all button instead of a Clear chip', 'woo-product-filter' ) ),
			'selected_clean_word'         => array( 'to' => 'show_clean_button_word', 'fn' => 'text', 'note' => __( 'The Clear text', 'woo-product-filter' ) ),
			'floating_mode'               => array( 'to' => 'mobile_drawer', 'fn' => 'bool', 'always' => true, 'note' => __( 'Floating filter becomes the drawer', 'woo-product-filter' ) ),
			'display_hide_button_mobile'  => array( 'to' => 'mobile_drawer', 'fn' => 'bool', 'always' => true, 'note' => __( 'Hide behind a button on phones becomes the drawer', 'woo-product-filter' ) ),
			'display_hide_button'         => array( 'to' => 'mobile_drawer_always', 'fn' => 'bool', 'always' => true, 'note' => __( 'Hide behind a button on desktop becomes the drawer on every screen', 'woo-product-filter' ) ),
			'hide_button_show_text'       => array( 'to' => 'mobile_drawer_text', 'fn' => 'text', 'note' => __( 'The button text', 'woo-product-filter' ) ),
			'display_product_variations'  => array( 'to' => 'variations_as_products', 'fn' => 'bool', 'always' => true, 'note' => __( 'Matching variations in the results', 'woo-product-filter' ) ),
			'scroll_after_filtration'     => array( 'to' => null, 'note' => __( '4.0 scrolls to the products when they are out of view', 'woo-product-filter' ) ),
			'display_view_more'           => array( 'to' => null, 'note' => __( '4.0 folds long lists behind "Show more" per block (Show this many rows)', 'woo-product-filter' ) ),
			'ajax_leave_products'         => array( 'to' => null, 'note' => __( '4.0 keeps the old products on screen while loading', 'woo-product-filter' ) ),
			'use_category_slug'           => array( 'to' => null, 'note' => __( '4.0 always writes words in the address', 'woo-product-filter' ) ),
			// Block level.
			'f_show_hierarchical'         => array( 'to' => null, 'block' => true, 'note' => __( '4.0 shows categories as a tree when the taxonomy is hierarchical', 'woo-product-filter' ) ),
			'f_dropdown_search'           => array( 'to' => 'f_show_search_input', 'fn' => 'bool', 'always' => true, 'block' => true, 'note' => __( 'Dropdown search becomes the search box above the list', 'woo-product-filter' ) ),
			// 4.1.3: only when on. With 'always' an off "while filtering" overwrote the block's own "Hide empty" (same 4.0 key),
			// so a block that hid empty choices on the classic engine listed every value of the attribute after the switch.
			'f_hide_empty_active'         => array( 'to' => 'f_hide_empty', 'fn' => 'bool', 'block' => true, 'note' => __( 'Hide empty choices', 'woo-product-filter' ) ),
			'f_skin_type'                 => array( 'to' => null, 'block' => true, 'note' => __( '4.0 has one slider look, coloured by the accent', 'woo-product-filter' ) ),
			'f_colors_singleselect'       => array( 'to' => 'f_single_select', 'fn' => 'bool', 'always' => true, 'block' => true, 'note' => __( 'One swatch at a time', 'woo-product-filter' ) ),
			'f_text_singleselection'      => array( 'to' => 'f_single_select', 'fn' => 'bool', 'always' => true, 'block' => true, 'note' => __( 'One value at a time', 'woo-product-filter' ) ),
			'f_buttons_multiselect'       => array( 'to' => 'f_single_select', 'fn' => 'not_bool', 'always' => true, 'block' => true, 'note' => __( 'Buttons: one at a time unless multi select was on', 'woo-product-filter' ) ),
			'f_max_show_more'             => array( 'to' => null, 'block' => true, 'note' => __( '4.0 folds by rows ("Show this many rows")', 'woo-product-filter' ) ),
		);
	}

	private static function convert( $fn, $value ) {
		$v = is_array( $value ) ? '' : (string) $value;
		switch ( $fn ) {
			case 'bool':
				return in_array( strtolower( $v ), array( '1', 'on', 'true', 'yes' ), true ) ? '1' : '0';
			case 'not_bool':
				return in_array( strtolower( $v ), array( '1', 'on', 'true', 'yes' ), true ) ? '0' : '1';
			case 'not_button':
				// show_filtering_button: '1' / 'yes' = shoppers press Filter -> auto update off.
				return in_array( strtolower( $v ), array( '1', 'on', 'true', 'yes' ), true ) ? '0' : '1';
			case 'int':
				return (string) (int) $v;
			default:
				return sanitize_text_field( $v );
		}
	}

	/* ------------------------------------------------------------------ analysis */

	/**
	 * Classic-only controls (main and block) with their defaults, from the builder schema.
	 */
	private static function classicIndex( $settings ) {
		static $idx = null;
		if ( null !== $idx ) {
			return $idx;
		}
		$idx = array( 'main' => array(), 'block' => array() );
		if ( ! class_exists( 'WooBeWoo_PF_Admin_Schema' ) ) {
			require_once WPF_MODULES_DIR . 'woofilters' . WPF_DS . 'admin-schema.php'; // only the builder loads it otherwise
		}
		try {
			$schema = WooBeWoo_PF_Admin_Schema::build( $settings );
		} catch ( Throwable $e ) {
			$idx = null; // unknown: analyze() then refuses to auto-switch
			return array( 'main' => array(), 'block' => array(), 'unknown' => true );
		}
		$idx['defaults'] = isset( $schema['defaults'] ) && is_array( $schema['defaults'] ) ? $schema['defaults'] : array();
		// 3.x saved every setting with its default as the value: the untouched 3.4.7 filter tells which values those are.
		$classic = include WPF_MODULES_DIR . 'woofilters' . WPF_DS . 'classic-defaults.php';
		if ( is_array( $classic ) ) {
			$idx['defaults'] = array_merge( $idx['defaults'], $classic );
		}
		foreach ( (array) $schema['controls'] as $c ) {
			if ( ! empty( $c['classicOnly'] ) && ! empty( $c['key'] ) ) {
				$idx[ 'block' === $c['scope'] ? 'block' : 'main' ][ $c['key'] ] = $c;
			}
		}
		foreach ( (array) $schema['mainKeys'] as $key => $def ) {
			if ( ! empty( $def['classicOnly'] ) && ! isset( $idx['main'][ $key ] ) ) {
				$idx['main'][ $key ] = array_merge( $def, array( 'key' => $key ) );
			}
		}
		foreach ( (array) $schema['blockKeys'] as $key => $def ) {
			if ( ! empty( $def['classicOnly'] ) && ! isset( $idx['block'][ $key ] ) ) {
				$idx['block'][ $key ] = array_merge( $def, array( 'key' => $key ) );
			}
		}
		return $idx;
	}

	/**
	 * Is this stored value something the owner set? 3.x saved every setting with its default as the value, so a
	 * value equal to the 3.x default (the engine defaults, Pro's included) or to the control default is not "in use".
	 */
	private static function inUse( $def, $value, $classicDefault = null ) {
		if ( is_array( $value ) ) {
			return count( array_filter( $value, 'strlen' ) ) > 0;
		}
		$v    = trim( (string) $value );
		$type = isset( $def['type'] ) ? $def['type'] : 'text';
		if ( 'hidden' === $type ) {
			return false;
		}
		if ( null !== $classicDefault && ! is_array( $classicDefault ) && strcasecmp( trim( (string) $classicDefault ), $v ) === 0 ) {
			return false;
		}
		if ( in_array( $v, array( '', '0', 'no', 'off' ), true ) && 'text' !== $type ) {
			return false;
		}
		$default = isset( $def['default'] ) ? (string) $def['default'] : '';
		if ( 'switch' === $type ) {
			$on = isset( $def['on'] ) ? (string) $def['on'] : '1';
			return $v === $on && $default !== $on;
		}
		if ( '' === $v ) {
			return false;
		}
		if ( '' === $default && ( 'select' === $type || 'pictures' === $type ) && ! empty( $def['options'] ) && is_array( $def['options'] ) ) {
			$keys    = array_keys( $def['options'] );
			$default = (string) reset( $keys );
		}
		return $v !== $default;
	}

	/**
	 * Blocks of a filter's settings: filters.order (JSON or array), or the filters array of older shapes.
	 *
	 * @since 4.0.1
	 */
	public static function blocksOf( $s ) {
		$f = isset( $s['filters'] ) ? $s['filters'] : array();
		if ( is_array( $f ) && array_key_exists( 'order', $f ) ) {
			$f = $f['order'];
		}
		if ( is_string( $f ) ) {
			$f = json_decode( $f, true );
		}
		return is_array( $f ) ? array_values( array_filter( $f, 'is_array' ) ) : array();
	}

	/**
	 * Blocks the 4.0 engine cannot draw as set up: a slider on an attribute whose values carry no numbers (drawn as a
	 * list). 4.1.0: a second block on the same facet, parent terms in "Only these choices" and attribute sliders over
	 * numeric values are drawn as in 3.x.
	 *
	 * @since 4.0.1
	 */
	public static function unsupportedBlocks( $blocks ) {
		$out = array();
		if ( ! class_exists( 'WooBeWoo_PF_Engine' ) || ! class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
			return $out;
		}
		$taken = array();
		foreach ( (array) $blocks as $i => $b ) {
			$s = ( isset( $b['settings'] ) && is_array( $b['settings'] ) ) ? $b['settings'] : array();
			if ( isset( $s['f_enable'] ) && in_array( $s['f_enable'], array( false, '', '0', 0 ), true ) ) {
				continue;
			}
			$title = ( isset( $s['f_title'] ) && '' !== (string) $s['f_title'] ) ? (string) $s['f_title'] : ( isset( $b['id'] ) ? (string) $b['id'] : (string) $i );
			$nb    = WooBeWoo_PF_Engine::normalize_block( $b );
			if ( ! $nb ) {
				continue;
			}
			$u = WooBeWoo_PF_Engine::unique_block( $nb, $taken );
			if ( ! $u ) {
				continue;
			}
			$taken[ $u['key'] ] = $u;
			if ( 'terms' === $u['kind'] && ! empty( $u['taxonomy'] ) && 'slider' === WooBeWoo_PF_Frontend4::display_type( $b, 'terms' ) ) {
				// 4.1.0: the slider runs over the numbers in the value names; values without numbers keep the list look.
				$numeric = 0;
				$names   = get_terms( array( 'taxonomy' => $u['taxonomy'], 'hide_empty' => false, 'fields' => 'names' ) );
				foreach ( is_wp_error( $names ) ? array() : (array) $names as $name ) {
					if ( null !== WooBeWoo_PF_Frontend4::term_number( $name ) ) {
						++$numeric;
					}
				}
				if ( $numeric < 2 ) {
					$out[] = array( 'key' => 'f_frontend_type', 'block' => (string) $i, 'label' => $title, 'note' => __( 'The values of this attribute are not numbers, so the slider shows as a list', 'woo-product-filter' ) );
				}
			}
		}
		return $out;
	}

	/**
	 * What switching one filter to 4.0 changes.
	 *
	 * @return array id, title, engine, mapped[], dropped[], css, js, addons[], placement, auto_ok, reasons[]
	 */
	public static function analyze( $filter ) {
		$s      = isset( $filter['settings']['settings'] ) ? $filter['settings']['settings'] : array();
		$rules  = self::rules();
		$idx    = self::classicIndex( $filter['settings'] );
		$out    = array(
			'id'        => (int) $filter['id'],
			'title'     => (string) $filter['title'],
			'engine'    => class_exists( 'WooBeWoo_PF_Frontend4' ) ? WooBeWoo_PF_Frontend4::engine_of( $filter['id'], $filter['settings'] ) : 'legacy',
			'mapped'    => array(),
			'dropped'   => array(),
			'css'       => ! empty( $s['css_editor'] ),
			'js'        => ! empty( $s['js_editor'] ),
			'addons'    => array(),
			'placement' => isset( $s['wbw_placement'] ) ? (string) $s['wbw_placement'] : '',
			'reasons'   => array(),
		);
		foreach ( $idx['main'] as $key => $def ) {
			if ( ! array_key_exists( $key, $s ) ) {
				continue;
			}
			$used  = self::inUse( $def, $s[ $key ], isset( $idx['defaults'][ $key ] ) ? $idx['defaults'][ $key ] : null );
			$label = isset( $def['label'] ) ? $def['label'] : $key;
			// 4.1.0: a setting that only matters while another switch is on (the redirect page while "Redirect after a pick" is off).
			if ( $used && isset( $rules[ $key ]['needs'] ) && '1' !== self::convert( 'bool', isset( $s[ $rules[ $key ]['needs'] ] ) ? $s[ $rules[ $key ]['needs'] ] : '' ) ) {
				continue;
			}
			if ( isset( $rules[ $key ] ) && ! empty( $rules[ $key ]['to'] ) && ( $used || ! empty( $rules[ $key ]['always'] ) ) ) {
				// Lossless: the 4.0 key takes the classic value (also when it is the 3.x default, so the behaviour stays).
				$r = $rules[ $key ];
				$out['mapped'][] = array( 'key' => $key, 'label' => $label, 'to' => $r['to'], 'value' => self::convert( isset( $r['fn'] ) ? $r['fn'] : 'text', $s[ $key ] ), 'note' => $r['note'], 'changed' => $used );
				continue;
			}
			if ( ! $used ) {
				continue;
			}
			if ( isset( $rules[ $key ] ) ) {
				$r = $rules[ $key ];
				if ( ! empty( $r['to'] ) ) {
					$out['mapped'][] = array( 'key' => $key, 'label' => $label, 'to' => $r['to'], 'value' => self::convert( isset( $r['fn'] ) ? $r['fn'] : 'text', $s[ $key ] ), 'note' => $r['note'], 'changed' => true );
				} else {
					$out['dropped'][] = array( 'key' => $key, 'label' => $label, 'note' => $r['note'] );
				}
			} else {
				$out['dropped'][] = array( 'key' => $key, 'label' => $label, 'note' => __( 'Not in the 4.0 engine', 'woo-product-filter' ) );
			}
		}
		// Block level. 4.0.1: saved filters keep their blocks as JSON in filters.order; reading the filters array itself
		// meant no block was ever checked.
		$blocks = self::blocksOf( $s );
		foreach ( $blocks as $bkey => $b ) {
			if ( ! is_array( $b ) || empty( $b['settings'] ) || ! is_array( $b['settings'] ) ) {
				continue;
			}
			$bt = isset( $b['settings']['f_title'] ) && '' !== $b['settings']['f_title'] ? $b['settings']['f_title'] : ( isset( $b['settings']['f_name'] ) ? $b['settings']['f_name'] : (string) $bkey );
			foreach ( $idx['block'] as $key => $def ) {
				$root = preg_replace( '/\[.*$/', '', $key );
				if ( ! array_key_exists( $root, $b['settings'] ) ) {
					continue;
				}
				// 4.0.1: the rule's block list holds block types (wpfCategory …); f_name is the block's display name.
				$btype = isset( $b['id'] ) ? (string) $b['id'] : '';
				if ( ! empty( $def['blocks'] ) && is_array( $def['blocks'] ) && '' !== $btype && ! in_array( $btype, $def['blocks'], true ) ) {
					continue;
				}
				$used  = self::inUse( $def, $b['settings'][ $root ], isset( $idx['defaults'][ $root ] ) ? $idx['defaults'][ $root ] : null );
				$label = ( isset( $def['label'] ) ? $def['label'] : $root ) . ' (' . $bt . ')';
				if ( isset( $rules[ $root ] ) && ! empty( $rules[ $root ]['to'] ) && ( $used || ! empty( $rules[ $root ]['always'] ) ) ) {
					$r = $rules[ $root ];
					$out['mapped'][] = array( 'key' => $root, 'block' => (string) $bkey, 'label' => $label, 'to' => $r['to'], 'value' => self::convert( isset( $r['fn'] ) ? $r['fn'] : 'text', $b['settings'][ $root ] ), 'note' => $r['note'], 'changed' => $used );
					continue;
				}
				if ( ! $used ) {
					continue;
				}
				if ( isset( $rules[ $root ] ) ) {
					$r = $rules[ $root ];
					if ( ! empty( $r['to'] ) ) {
						$out['mapped'][] = array( 'key' => $root, 'block' => (string) $bkey, 'label' => $label, 'to' => $r['to'], 'value' => self::convert( isset( $r['fn'] ) ? $r['fn'] : 'text', $b['settings'][ $root ] ), 'note' => $r['note'] );
					} else {
						$out['dropped'][] = array( 'key' => $root, 'block' => (string) $bkey, 'label' => $label, 'note' => $r['note'] );
					}
				} else {
					$out['dropped'][] = array( 'key' => $root, 'block' => (string) $bkey, 'label' => $label, 'note' => __( 'Not in the 4.0 engine', 'woo-product-filter' ) );
				}
			}
		}
		// 4.1.0 (plan G): the classic look carried over where the 4.0 engine has a setting for it.
		self::lookMappings( $s, $blocks, $out );
		// 4.0.1: blocks the 4.0 engine drops or cannot draw as set up.
		foreach ( self::unsupportedBlocks( $blocks ) as $u ) {
			$out['dropped'][] = $u;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( self::addonPlugins() as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$out['addons'][] = $name;
			}
		}
		$out['auto_ok'] = true;
		if ( ! empty( $idx['unknown'] ) ) {
			$out['auto_ok']   = false;
			$out['reasons'][] = __( 'the settings could not be analysed', 'woo-product-filter' );
		}
		// 4.1.0: a mapped setting is carried over (the 4.0 key takes its value), so only a dropped one blocks the switch.
		if ( $out['dropped'] ) {
			$out['auto_ok']   = false;
			$out['reasons'][] = __( 'uses settings only the classic engine reads', 'woo-product-filter' );
		}
		if ( $out['css'] || $out['js'] ) {
			$out['auto_ok']   = false;
			$out['reasons'][] = __( 'has custom CSS or JavaScript', 'woo-product-filter' );
		}
		// A filter placed by shortcode, widget or builder on a site with an add-on grid plugin may sit next to one of
		// its grids: the owner checks it. Filters on the shop / category pages (sidebar, above) are not affected.
		if ( $out['addons'] && ! in_array( $out['placement'], array( 'sidebar', 'above', 'drawer' ), true ) ) {
			$out['auto_ok']   = false;
			$out['reasons'][] = sprintf( __( 'a page-builder grid plugin is active (%s)', 'woo-product-filter' ), implode( ', ', $out['addons'] ) );
		}
		return apply_filters( 'woobewoo_pf_engine_migration_analysis', $out, $filter );
	}

	/* ------------------------------------------------------------------ switching */

	private static function row( $id ) {
		return WooBeWoo_PF_Db::get( 'SELECT id, title, setting_data FROM `@__filters` WHERE id = %d', 'row', ARRAY_A, array( (int) $id ) );
	}

	private static function filterOf( $id ) {
		$row = self::row( $id );
		if ( ! $row ) {
			return null;
		}
		$s = function_exists( 'woobewoo_pf_decode_settings' ) ? woobewoo_pf_decode_settings( $row['setting_data'] ) : maybe_unserialize( $row['setting_data'] );
		if ( ! is_array( $s ) ) {
			$s = array();
		}
		if ( ! isset( $s['settings'] ) || ! is_array( $s['settings'] ) ) {
			$s['settings'] = array();
		}
		return array( 'id' => (int) $row['id'], 'title' => (string) $row['title'], 'settings' => $s, 'raw' => $row['setting_data'] );
	}

	private static function writeSettings( $id, $settings ) {
		// Stored the way the builder stores it (serialized): the admin list and 3.x code paths read that; JSON rows are
		// read by the storefront only.
		$encoded = maybe_serialize( $settings );
		$ok      = WooBeWoo_PF_Db::query( 'UPDATE `@__filters` SET setting_data = %s WHERE id = %d', false, array( $encoded, (int) $id ) );
		if ( $ok ) {
			if ( class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
				WooBeWoo_PF_Frontend4::flush_filters();
			}
			do_action( 'woobewoo_pf_filter_restored', (int) $id );
			$module = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' );
			if ( $module && method_exists( $module->getModel( 'woofilters' ), 'getFiltersMetaKeys' ) ) {
				$module->getModel( 'woofilters' )->getFiltersMetaKeys( (int) $id, true );
			}
		}
		return (bool) $ok;
	}

	private static function versions() {
		$module = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' );
		return $module && method_exists( $module, 'getModel' ) ? $module->getModel( 'versions' ) : null;
	}

	/**
	 * 4.1.0 (plan G): a switched filter keeps the classic look where the 4.0 engine has a setting for it. The compact
	 * preset is the closest to the classic lists; two to four choices stay a list (4.0 shows them as tabs otherwise);
	 * the first colour the classic filter set for its Filter button, ticked boxes, slider or picked buttons becomes
	 * the accent. Each lands as a mapped entry (not "changed": the shopper sees what they saw).
	 */
	private static function lookMappings( $s, $blocks, &$out ) {
		$out['mapped'][] = array( 'key' => 'wbw_style', 'label' => __( 'Look preset', 'woo-product-filter' ), 'to' => 'wbw_style', 'value' => 'compact', 'note' => __( 'Compact: the closest to the classic lists', 'woo-product-filter' ), 'changed' => false );
		$notLists = array( 'wpfPrice', 'wpfPriceRange', 'wpfSortBy', 'wpfSearchText', 'wpfSearchNumber', 'wpfPerPage', 'wpfAlpha', 'wpfPlainWords', 'wpfYmm', 'wpfDate', 'wpfDimensions', 'wpfStockQty', 'wpfHidden' );
		$accent   = '';
		$from     = array();
		$fromBlk  = '';
		// Filter level (the Pro design tab): the Filter button colour, then the ticked box colour.
		$styles = isset( $s['styles'] ) && is_array( $s['styles'] ) ? $s['styles'] : array();
		$desk   = isset( $styles['fdesktop'] ) && is_array( $styles['fdesktop'] ) ? $styles['fdesktop'] : array();
		$cands  = array(
			array( 'use_button_styles', 'button_bg_color', __( 'Button colour', 'woo-product-filter' ), self::firstOf( array( $styles, $s ), 'button_bg_color' ) ),
			array( 'use_block_styles', 'block_checkbox_checked_color', __( 'Ticked box colour', 'woo-product-filter' ), self::firstOf( array( $desk, $styles, $s ), 'block_checkbox_checked_color' ) ),
		);
		foreach ( $cands as $c ) {
			$hex = self::accentHex( $c[3] );
			if ( '' !== $hex && '1' === self::convert( 'bool', isset( $s[ $c[0] ] ) ? $s[ $c[0] ] : '' ) ) {
				$accent = $hex;
				$from   = array( 'key' => $c[1], 'label' => $c[2] );
				break;
			}
		}
		foreach ( $blocks as $bkey => $b ) {
			if ( ! is_array( $b ) || empty( $b['settings'] ) || ! is_array( $b['settings'] ) ) {
				continue;
			}
			$bs = $b['settings'];
			if ( isset( $bs['f_enable'] ) && in_array( $bs['f_enable'], array( false, '', '0', 0 ), true ) ) {
				continue;
			}
			$btype = isset( $b['id'] ) ? (string) $b['id'] : '';
			$bt    = isset( $bs['f_title'] ) && '' !== $bs['f_title'] ? $bs['f_title'] : ( isset( $bs['f_name'] ) ? $bs['f_name'] : (string) $bkey );
			if ( ! in_array( $btype, $notLists, true ) ) {
				$out['mapped'][] = array( 'key' => 'f_few_as_tabs', 'block' => (string) $bkey, 'label' => __( 'Short lists as tabs', 'woo-product-filter' ) . ' (' . $bt . ')', 'to' => 'f_few_as_tabs', 'value' => '0', 'note' => __( 'Off: two to four choices stay a list, as on the classic engine', 'woo-product-filter' ), 'changed' => false );
			}
			// Block level: the slider colour, then the picked button and switch colours (black and white are the 3.x defaults).
			if ( '' === $accent ) {
				foreach ( array( 'f_skin_color' => __( 'Slider colour', 'woo-product-filter' ), 'f_buttons_bg_color_checked' => __( 'Picked button colour', 'woo-product-filter' ), 'f_switch_color_checked' => __( 'Switch colour when on', 'woo-product-filter' ) ) as $k => $label ) {
					$hex = isset( $bs[ $k ] ) ? self::accentHex( $bs[ $k ] ) : '';
					if ( '' !== $hex && ! in_array( $hex, array( '#ffffff', '#000000' ), true ) ) {
						$accent  = $hex;
						$from    = array( 'key' => $k, 'label' => $label . ' (' . $bt . ')' );
						$fromBlk = (string) $bkey;
						break;
					}
				}
			}
		}
		if ( '' !== $accent ) {
			$out['mapped'][] = array_merge( $from, array( 'to' => 'wbw_accent', 'value' => $accent, 'note' => __( 'Becomes the accent colour (buttons, picked choices, slider fill)', 'woo-product-filter' ), 'changed' => false ) );
			// Carried over, so no longer listed as dropped. (The accent is a filter-level key: no 'block' on its entry.)
			foreach ( $out['dropped'] as $i => $d ) {
				if ( isset( $d['key'] ) && $d['key'] === $from['key'] && ( isset( $d['block'] ) ? (string) $d['block'] : '' ) === $fromBlk ) {
					unset( $out['dropped'][ $i ] );
				}
			}
			$out['dropped'] = array_values( $out['dropped'] );
		}
	}

	private static function firstOf( $arrays, $key ) {
		foreach ( $arrays as $a ) {
			if ( is_array( $a ) && isset( $a[ $key ] ) && '' !== $a[ $key ] ) {
				return $a[ $key ];
			}
		}
		return '';
	}

	/** A 3 or 6 digit hex colour as "#rrggbb", or '' for anything else (rgba, names, empty). */
	private static function accentHex( $v ) {
		$v = strtolower( trim( (string) $v ) );
		if ( ! preg_match( '/^#?([0-9a-f]{6}|[0-9a-f]{3})$/', $v, $m ) ) {
			return '';
		}
		$h = $m[1];
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		return '#' . $h;
	}

	/**
	 * 4.1.0: blocks live as JSON in filters.order (4.0.1 read them from there; the write side still expected a plain
	 * array, so no block-level mapping ever landed). $i counts the blocks the way blocksOf() does.
	 */
	private static function writeBlockSetting( &$settings, $i, $key, $value ) {
		if ( ! isset( $settings['settings']['filters'] ) || ! is_array( $settings['settings']['filters'] ) ) {
			return;
		}
		$f    = &$settings['settings']['filters'];
		$json = array_key_exists( 'order', $f ) && is_string( $f['order'] );
		$list = array_key_exists( 'order', $f ) ? ( $json ? json_decode( $f['order'], true ) : $f['order'] ) : $f;
		if ( ! is_array( $list ) ) {
			return;
		}
		$n = 0;
		foreach ( $list as $k => $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			if ( $n === $i ) {
				if ( ! isset( $list[ $k ]['settings'] ) || ! is_array( $list[ $k ]['settings'] ) ) {
					$list[ $k ]['settings'] = array();
				}
				$list[ $k ]['settings'][ $key ] = $value;
				break;
			}
			$n++;
		}
		if ( array_key_exists( 'order', $f ) ) {
			$f['order'] = $json ? wp_json_encode( $list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : $list;
		} else {
			$f = $list;
		}
	}

	/**
	 * Apply the analysis to a settings array: mapped keys written, engine set, CSS flag set. Returns the new settings.
	 */
	public static function migratedSettings( $filter, $analysis = null ) {
		$analysis = $analysis ? $analysis : self::analyze( $filter );
		$settings = $filter['settings'];
		foreach ( $analysis['mapped'] as $m ) {
			// 4.1.0: the first block is "0", which empty() took for "no block".
			if ( isset( $m['block'] ) && '' !== (string) $m['block'] ) {
				self::writeBlockSetting( $settings, (int) $m['block'], $m['to'], $m['value'] );
			} else {
				$settings['settings'][ $m['to'] ] = $m['value'];
			}
		}
		$settings['settings']['frontend_engine']  = '4';
		$settings['settings']['legacy_css_check'] = ( $analysis['css'] || $analysis['js'] ) ? '1' : '0';
		return $settings;
	}

	/**
	 * Switch one filter to the 4.0 engine. $mode: 'auto' | 'manual'.
	 */
	public static function switchTo4( $id, $mode = 'manual' ) {
		$filter = self::filterOf( $id );
		if ( ! $filter ) {
			return new WP_Error( 'wpf_no_filter', __( 'Filter not found.', 'woo-product-filter' ) );
		}
		if ( class_exists( 'WooBeWoo_PF_Frontend4' ) && WooBeWoo_PF_Frontend4::is_engine4( $filter['id'], $filter['settings'] ) ) {
			return new WP_Error( 'wpf_already', __( 'This filter already runs the 4.0 engine.', 'woo-product-filter' ) );
		}
		$analysis = self::analyze( $filter );
		$versions = self::versions();
		if ( $versions ) {
			$versions->snapshot( $filter['id'] );
		}
		$snap                 = get_option( self::OPT_SNAP, array() );
		$snap[ $filter['id'] ] = array(
			'title'   => $filter['title'],
			'raw'     => $filter['raw'],
			'when'    => current_time( 'mysql', true ),
			'version' => WPF_VERSION,
			'mode'    => $mode,
		);
		update_option( self::OPT_SNAP, $snap, false );
		$new = self::migratedSettings( $filter, $analysis );
		if ( ! self::writeSettings( $filter['id'], $new ) ) {
			return new WP_Error( 'wpf_write', __( 'The filter could not be saved.', 'woo-product-filter' ) );
		}
		// Verify what landed: the same blocks (type and order; 4.1.0 writes block settings) and at least as many settings
		// as before, or put the row back at once.
		$check = self::filterOf( $filter['id'] );
		$was   = isset( $filter['settings']['settings'] ) ? $filter['settings']['settings'] : array();
		$now   = $check && isset( $check['settings']['settings'] ) ? $check['settings']['settings'] : array();
		$wasB  = wp_json_encode( wp_list_pluck( self::blocksOf( $was ), 'id' ) );
		$nowB  = wp_json_encode( wp_list_pluck( self::blocksOf( $now ), 'id' ) );
		if ( ! $check || count( $now ) < count( $was ) || $wasB !== $nowB || '4' !== (string) ( isset( $now['frontend_engine'] ) ? $now['frontend_engine'] : '' ) ) {
			WooBeWoo_PF_Db::query( 'UPDATE `@__filters` SET setting_data = %s WHERE id = %d', false, array( (string) $filter['raw'], (int) $filter['id'] ) );
			WooBeWoo_PF_Frontend4::flush_filters();
			unset( $snap[ $filter['id'] ] );
			update_option( self::OPT_SNAP, $snap, false );
			$why = sprintf( 'settings %d -> %d, blocks %s, engine %s', count( $was ), count( $now ), $wasB === $nowB ? 'same' : 'changed', isset( $now['frontend_engine'] ) ? $now['frontend_engine'] : 'none' );
			update_option( 'wpf_engine_migration_last_error', array( 'id' => (int) $filter['id'], 'when' => current_time( 'mysql', true ), 'why' => $why, 'raw_len' => strlen( (string) $filter['raw'] ), 'json_len' => strlen( (string) ( function_exists( 'woobewoo_pf_encode_settings' ) ? woobewoo_pf_encode_settings( $new ) : '' ) ) ), false );
			return new WP_Error( 'wpf_verify', sprintf( __( 'The switch was undone: the saved filter did not read back correctly (%s).', 'woo-product-filter' ), $why ) );
		}
		if ( $versions ) {
			$versions->snapshot( $filter['id'] );
		}
		$seen = array_map( 'intval', (array) get_option( 'wpf_filters_engine4_seen', array() ) );
		if ( ! in_array( (int) $filter['id'], $seen, true ) ) {
			$seen[] = (int) $filter['id'];
			update_option( 'wpf_filters_engine4_seen', $seen, false );
		}
		self::log( $filter['id'], $filter['title'], $mode, $analysis );
		do_action( 'woobewoo_pf_engine_switched', (int) $filter['id'], '4', $mode, $analysis );
		return $analysis;
	}

	/**
	 * Put the pre-switch row back.
	 */
	public static function revert( $id ) {
		$snap = get_option( self::OPT_SNAP, array() );
		if ( empty( $snap[ (int) $id ] ) ) {
			return new WP_Error( 'wpf_no_snap', __( 'No copy of the classic version of this filter is kept.', 'woo-product-filter' ) );
		}
		$versions = self::versions();
		if ( $versions ) {
			$versions->snapshot( (int) $id );
		}
		$ok = WooBeWoo_PF_Db::query( 'UPDATE `@__filters` SET setting_data = %s WHERE id = %d', false, array( (string) $snap[ (int) $id ]['raw'], (int) $id ) );
		if ( ! $ok ) {
			return new WP_Error( 'wpf_write', __( 'The filter could not be saved.', 'woo-product-filter' ) );
		}
		if ( class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
			WooBeWoo_PF_Frontend4::flush_filters();
		}
		do_action( 'woobewoo_pf_filter_restored', (int) $id );
		$seen = array_map( 'intval', (array) get_option( 'wpf_filters_engine4_seen', array() ) );
		update_option( 'wpf_filters_engine4_seen', array_values( array_diff( $seen, array( (int) $id ) ) ), false );
		if ( $versions ) {
			$versions->snapshot( (int) $id );
		}
		unset( $snap[ (int) $id ] );
		update_option( self::OPT_SNAP, $snap, false );
		$row = self::row( $id );
		self::log( (int) $id, $row ? $row['title'] : '', 'revert', null );
		do_action( 'woobewoo_pf_engine_switched', (int) $id, 'legacy', 'revert', null );
		return true;
	}

	private static function log( $id, $title, $mode, $analysis ) {
		$log   = get_option( self::OPT_LOG, array() );
		$log[] = array(
			'id'      => (int) $id,
			'title'   => (string) $title,
			'when'    => current_time( 'mysql', true ),
			'mode'    => $mode,
			'version' => WPF_VERSION,
			'mapped'  => $analysis ? wp_list_pluck( $analysis['mapped'], 'label' ) : array(),
			'dropped' => $analysis ? wp_list_pluck( $analysis['dropped'], 'label' ) : array(),
			'css'     => $analysis ? (bool) ( $analysis['css'] || $analysis['js'] ) : false,
			'user'    => get_current_user_id(),
		);
		update_option( self::OPT_LOG, array_slice( $log, -200 ), false );
	}

	/**
	 * On update: switch every classic filter where nothing changes. Once per plugin version.
	 */
	public static function maybeAutoSwitch() {
		if ( self::f4ClassicMode() || ! current_user_can( 'manage_options' ) || (string) get_option( self::OPT_AUTO ) === WPF_VERSION ) {
			return;
		}
		update_option( self::OPT_AUTO, WPF_VERSION, true );
		self::autoSwitch();
	}

	public static function autoSwitch() {
		// Off by default (4.0.0 release): the full 248 URL regression showed that even a filter with default settings answers
		// some classic links differently on 4.0 (category words, backorder = in stock, price bounds, sort ties, comma = AND
		// links). The owner switches from the Filters screen, with the preview; `woobewoo_pf_engine_autoswitch` turns the
		// automatic switch back on.
		if ( ! class_exists( 'WooBeWoo_PF_Frontend4' ) || ! apply_filters( 'woobewoo_pf_engine_autoswitch', false ) ) {
			return array();
		}
		$done = array();
		foreach ( WooBeWoo_PF_Frontend4::filters() as $f ) {
			if ( WooBeWoo_PF_Frontend4::is_engine4( $f['id'], $f['settings'] ) ) {
				continue;
			}
			$a = self::analyze( $f );
			if ( ! $a['auto_ok'] ) {
				continue;
			}
			$r = self::switchTo4( $f['id'], 'auto' );
			if ( ! is_wp_error( $r ) ) {
				$done[] = $f['id'];
			}
		}
		if ( $done ) {
			set_transient( 'wpf_engine_autoswitch_notice', $done, WEEK_IN_SECONDS );
		}
		return $done;
	}

	/**
	 * Storefront URL that shows the filter as it would be on 4.0, without saving (wizard draft preview).
	 */
	public static function previewUrl( $id ) {
		$filter = self::filterOf( $id );
		if ( ! $filter ) {
			return '';
		}
		$setup = WooBeWoo_PF_Frame::_()->getModule( 'setup' );
		if ( ! $setup || ! method_exists( $setup->getModel(), 'saveDraftSettings' ) ) {
			return '';
		}
		$new     = self::migratedSettings( $filter );
		$draftId = $setup->getModel()->saveDraftSettings( $filter['title'], $new );
		if ( ! $draftId ) {
			return '';
		}
		$base = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		return add_query_arg( array( 'wpf_preview' => $draftId, 'wpf_preview_of' => (int) $id ), $base );
	}

	/* ------------------------------------------------------------------ Classic mode (4.1.3) */

	/**
	 * Filters 4.0 made that Classic mode turned classic, so turning it off gives them back the 4.0 engine.
	 */
	const OPT_CLASSIC_WAS4 = 'wpf_classic_mode_was4';

	/**
	 * Once, on the first request with 4.1.3: sites updated from 3.x whose filters all still run the classic engine get
	 * Classic mode, so nothing changes for them. Any other site keeps the 4.0 behaviour. The owner's own choice later
	 * (on or off) is never overwritten.
	 */
	public static function maybeClassicModeDefault() {
		if ( false !== get_option( self::CLASSIC_MODE_OPTION, false ) ) {
			return;
		}
		// wpf_filters_before_4: the filters that existed when 4.x first ran (empty on a new site).
		$before  = get_option( 'wpf_filters_before_4', false );
		$filters = WooBeWoo_PF_Frontend4::filters();
		$on      = is_array( $before ) && ! empty( $before ) && ! empty( $filters ) && ! get_option( self::OPT_SNAP, array() );
		if ( $on ) {
			foreach ( $filters as $f ) {
				if ( '4' === self::f4StoredEngine( $f['id'], $f['settings'] ) ) {
					$on = false;
					break;
				}
			}
		}
		update_option( self::CLASSIC_MODE_OPTION, $on ? '1' : '0', true );
		if ( $on ) {
			self::unscheduleIndex();
			self::log( 0, '', 'classic_mode_auto', null );
		}
	}

	/**
	 * What turning Classic mode on does to the filters: the switched ones go back to their classic copy, the ones made
	 * on 4.0 run the classic engine. Each: id => title.
	 */
	public static function classicModePlan() {
		$plan = array( 'restore' => array(), 'made4' => array() );
		$snap = (array) get_option( self::OPT_SNAP, array() );
		foreach ( WooBeWoo_PF_Frontend4::filters() as $f ) {
			if ( '4' !== self::f4StoredEngine( $f['id'], $f['settings'] ) ) {
				continue;
			}
			if ( ! empty( $snap[ (int) $f['id'] ] ) ) {
				$plan['restore'][ (int) $f['id'] ] = (string) $f['title'];
			} else {
				$plan['made4'][ (int) $f['id'] ] = (string) $f['title'];
			}
		}
		return $plan;
	}

	/**
	 * Turn Classic mode on: put back the classic copy of every switched filter, store the classic engine on the filters
	 * made on 4.0 (remembered for classicModeOff()), stop the index jobs.
	 */
	public static function classicModeOn() {
		$plan   = self::classicModePlan();
		$failed = array();
		foreach ( $plan['restore'] as $id => $title ) {
			if ( is_wp_error( self::revert( $id ) ) ) {
				$failed[] = $title;
			}
		}
		$was4 = array_map( 'intval', (array) get_option( self::OPT_CLASSIC_WAS4, array() ) );
		foreach ( $plan['made4'] as $id => $title ) {
			$f = self::filterOf( $id );
			if ( ! $f ) {
				continue;
			}
			$f['settings']['settings']['frontend_engine'] = 'legacy';
			if ( self::writeSettings( $id, $f['settings'] ) ) {
				$was4[] = (int) $id;
			} else {
				$failed[] = $title;
			}
		}
		update_option( self::OPT_CLASSIC_WAS4, array_values( array_unique( $was4 ) ), false );
		update_option( self::CLASSIC_MODE_OPTION, '1', true );
		WooBeWoo_PF_Frontend4::flush_filters();
		self::unscheduleIndex();
		self::log( 0, '', 'classic_mode_on', null );
		return array( 'restored' => count( $plan['restore'] ), 'made4' => count( $plan['made4'] ), 'failed' => $failed );
	}

	/**
	 * Turn Classic mode off: the filters made on 4.0 get the 4.0 engine back, the index is brought up to date in the
	 * background. Filters from 3.x stay classic until the owner moves them.
	 */
	public static function classicModeOff() {
		update_option( self::CLASSIC_MODE_OPTION, '0', true );
		foreach ( array_map( 'intval', (array) get_option( self::OPT_CLASSIC_WAS4, array() ) ) as $id ) {
			$f = self::filterOf( $id );
			if ( $f && 'legacy' === (string) ( isset( $f['settings']['settings']['frontend_engine'] ) ? $f['settings']['settings']['frontend_engine'] : '' ) ) {
				$f['settings']['settings']['frontend_engine'] = '4';
				self::writeSettings( $id, $f['settings'] );
			}
		}
		delete_option( self::OPT_CLASSIC_WAS4 );
		WooBeWoo_PF_Frontend4::flush_filters();
		WooBeWoo_PF_Index::maybe_install();
		WooBeWoo_PF_Index::schedule_full_rebuild();
		self::log( 0, '', 'classic_mode_off', null );
		return array( 'ok' => true );
	}

	/**
	 * Filters screen, Classic mode on: one line and the way out.
	 */
	public static function classicModeNotice() {
		if ( self::isHidden( 'classic_mode', 'on' ) ) {
			return;
		}
		$nonce = wp_create_nonce( self::AJAX );
		echo '<div class="notice notice-info is-dismissible wpf-classic-mode" data-wpf-notice="classic_mode" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( $nonce ) . '"><p>';
		echo '<strong>' . esc_html__( 'Classic mode is on.', 'woo-product-filter' ) . '</strong> ';
		echo esc_html__( 'Every filter runs the classic 3.x engine, the same as before 4.0, and new filters are classic too. Updates work as usual.', 'woo-product-filter' ) . ' ';
		echo '<button type="button" class="button button-small" data-classic="off" data-confirm="' . esc_attr__( 'Turn off Classic mode? Filters made before 4.0 keep running the classic engine, and you can move each one to 4.0 from this screen. The 4.0 product index is rebuilt in the background.', 'woo-product-filter' ) . '">' . esc_html__( 'Turn off Classic mode', 'woo-product-filter' ) . '</button>';
		echo '</p></div>';
		self::classicModeScript( '.wpf-classic-mode' );
		echo self::noticeScript(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script, values through wp_json_encode()
	}

	/**
	 * Script for the Classic mode buttons ([data-classic] inside $box).
	 */
	private static function classicModeScript( $box ) {
		?>
		<script>
		(function(){
			var box=document.querySelector(<?php echo wp_json_encode( $box ); ?>);if(!box){return;}
			box.addEventListener('click',function(e){
				var b=e.target.closest('button[data-classic]');if(!b){return;}
				if(!window.confirm(b.getAttribute('data-confirm'))){return;}
				b.disabled=true;
				var fd=new FormData();fd.append('action',<?php echo wp_json_encode( self::AJAX ); ?>);fd.append('_wpnonce',box.getAttribute('data-nonce'));fd.append('op','classic_'+b.getAttribute('data-classic'));
				fetch(box.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();}).then(function(r){
					if(!r||!r.success){alert((r&&r.data&&r.data.message)||'Error');b.disabled=false;return;}
					if(r.data&&r.data.failed&&r.data.failed.length){alert(<?php echo wp_json_encode( __( 'These filters could not be changed:', 'woo-product-filter' ) ); ?>+' '+r.data.failed.join(', '));}
					window.location.reload();
				}).catch(function(){b.disabled=false;});
			});
		})();
		</script>
		<?php
	}

	/* ------------------------------------------------------------------ admin */

	public static function classicFilters() {
		$out = array();
		if ( ! class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
			return $out;
		}
		foreach ( WooBeWoo_PF_Frontend4::filters() as $f ) {
			if ( ! WooBeWoo_PF_Frontend4::is_engine4( $f['id'], $f['settings'] ) ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	public static function switchedFilters() {
		$snap = get_option( self::OPT_SNAP, array() );
		$out  = array();
		foreach ( (array) $snap as $id => $s ) {
			$f = class_exists( 'WooBeWoo_PF_Frontend4' ) ? WooBeWoo_PF_Frontend4::filter( (int) $id ) : null;
			if ( $f && WooBeWoo_PF_Frontend4::is_engine4( $f['id'], $f['settings'] ) ) {
				$out[] = array_merge( $f, array( 'snap' => $s ) );
			}
		}
		return $out;
	}

	/**
	 * 4.0.1: filters 4.0.0 switched to the 4.0 engine on its own (mode "auto", classic copy kept) whose classic version
	 * uses something the 4.0 engine drops or shows differently. 4.0.0's check never read the blocks, so these were
	 * switched although they lose blocks or settings. Each row: id, title, when, items (plain words).
	 *
	 * @since 4.0.1
	 */
	public static function autoSwitchedToReview() {
		static $rows = null;
		if ( null !== $rows ) {
			return $rows;
		}
		$rows = array();
		$keep = array_map( 'intval', (array) get_option( self::OPT_KEEP4, array() ) );
		foreach ( self::switchedFilters() as $f ) {
			$snap = $f['snap'];
			if ( empty( $snap['mode'] ) || 'auto' !== $snap['mode'] || in_array( (int) $f['id'], $keep, true ) ) {
				continue;
			}
			$cacheKey = 'wpf_engine_review_' . (int) $f['id'] . '_' . md5( (string) $snap['when'] . WPF_VERSION );
			$items    = get_transient( $cacheKey );
			if ( ! is_array( $items ) ) {
				$classic = function_exists( 'woobewoo_pf_decode_settings' ) ? woobewoo_pf_decode_settings( $snap['raw'] ) : maybe_unserialize( $snap['raw'] );
				$a       = self::analyze( array( 'id' => (int) $f['id'], 'title' => (string) $f['title'], 'settings' => is_array( $classic ) ? $classic : array() ) );
				$items   = array();
				foreach ( $a['dropped'] as $d ) {
					$items[] = $d['label'] . ': ' . $d['note'];
				}
				foreach ( $a['mapped'] as $m ) {
					if ( ! empty( $m['changed'] ) ) {
						$items[] = $m['label'] . ': ' . $m['note'];
					}
				}
				if ( $a['css'] || $a['js'] ) {
					$items[] = __( 'Custom CSS / JavaScript written for the classic markup', 'woo-product-filter' );
				}
				set_transient( $cacheKey, $items, DAY_IN_SECONDS );
			}
			if ( $items ) {
				$rows[] = array( 'id' => (int) $f['id'], 'title' => (string) $f['title'], 'when' => (string) $snap['when'], 'items' => $items );
			}
		}
		return $rows;
	}

	/**
	 * 4.0.1: on the Dashboard, Plugins and Product Filter screens, list the filters 4.0.0 switched on its own that work
	 * differently now, with "Switch back to Classic" (restores the copy taken before the switch) and "Keep 4.0".
	 *
	 * @since 4.0.1
	 */
	public static function reviewNotice() {
		if ( self::f4ClassicMode() || ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		$sid    = $screen ? (string) $screen->id : '';
		if ( ! in_array( $sid, array( 'dashboard', 'plugins' ), true ) && false === strpos( $sid, 'wpf-' ) ) {
			return;
		}
		$rows = self::autoSwitchedToReview();
		if ( ! $rows || self::isHidden( 'review', self::noticeSig( 'review' ) ) ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible wpf-engine-review" data-wpf-notice="review" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::AJAX ) ) . '">';
		/* translators: %d: number of filters */
		echo '<p><strong>' . esc_html( sprintf( _n( 'Product Filter: %d filter was switched to the new 4.0 engine automatically and now works differently.', 'Product Filter: %d filters were switched to the new 4.0 engine automatically and now work differently.', count( $rows ), 'woo-product-filter' ), count( $rows ) ) ) . '</strong> ';
		echo esc_html__( 'Version 4.0.0 switched them on update. You can put each one back on the classic engine exactly as it was before the update; changes you made since then stay in its History.', 'woo-product-filter' ) . ' ';
		echo self::toggleButton( 'wpfEngineReviewDetails' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in toggleButton()
		echo '<div id="wpfEngineReviewDetails" hidden><ul class="wpf-engine-review__list">';
		foreach ( $rows as $r ) {
			echo '<li data-id="' . (int) $r['id'] . '"><strong>' . esc_html( $r['title'] ) . '</strong> <span class="wpf-engine-what">';
			/* translators: %s: date */
			echo esc_html( sprintf( __( 'switched on %s', 'woo-product-filter' ), date_i18n( get_option( 'date_format' ), strtotime( $r['when'] . ' UTC' ) ) ) ) . '</span><ul>';
			foreach ( array_slice( $r['items'], 0, 6 ) as $it ) {
				echo '<li>' . esc_html( $it ) . '</li>';
			}
			if ( count( $r['items'] ) > 6 ) {
				/* translators: %d: number of more items */
				echo '<li>' . esc_html( sprintf( __( 'and %d more', 'woo-product-filter' ), count( $r['items'] ) - 6 ) ) . '</li>';
			}
			echo '</ul><button type="button" class="button button-small button-primary" data-act="revert">' . esc_html__( 'Switch back to Classic', 'woo-product-filter' ) . '</button> ';
			echo '<button type="button" class="button button-small" data-act="keep4">' . esc_html__( 'Keep 4.0', 'woo-product-filter' ) . '</button></li>';
		}
		echo '</ul>';
		if ( count( $rows ) > 1 ) {
			echo '<p><button type="button" class="button" data-act="revert-all">' . esc_html__( 'Switch all back to Classic', 'woo-product-filter' ) . '</button></p>';
		}
		echo '</div></div>';
		?>
		<style>.wpf-engine-review__list{margin:0 0 8px 1em}.wpf-engine-review__list>li{margin-bottom:10px}.wpf-engine-review__list ul{list-style:disc;margin:2px 0 6px 1.5em}.wpf-engine-review .wpf-engine-what{color:#50575e}</style>
		<script>
		(function(){
			var box=document.querySelector('.wpf-engine-review');if(!box){return;}
			function send(op,id){var fd=new FormData();fd.append('action',<?php echo wp_json_encode( self::AJAX ); ?>);fd.append('_wpnonce',box.getAttribute('data-nonce'));fd.append('op',op);fd.append('id',id);return fetch(box.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();});}
			box.addEventListener('click',function(e){
				var b=e.target.closest('button[data-act]');if(!b){return;}
				var act=b.getAttribute('data-act');
				if(act==='revert-all'){
					if(!window.confirm(<?php echo wp_json_encode( __( 'Put every filter listed here back on the classic engine, as it was before the update?', 'woo-product-filter' ) ); ?>)){return;}
					b.disabled=true;
					var ids=[].map.call(box.querySelectorAll('li[data-id]'),function(li){return li.getAttribute('data-id');});
					ids.reduce(function(p,id){return p.then(function(){return send('revert',id);});},Promise.resolve()).then(function(){window.location.reload();});
					return;
				}
				var li=b.closest('li[data-id]'),id=li.getAttribute('data-id');
				if(act==='revert'&&!window.confirm(<?php echo wp_json_encode( __( 'Put this filter back on the classic engine, as it was before the update?', 'woo-product-filter' ) ); ?>)){return;}
				b.disabled=true;
				send(act,id).then(function(r){
					if(!r||!r.success){alert((r&&r.data&&r.data.message)||'Error');b.disabled=false;return;}
					li.parentNode.removeChild(li);
					if(!box.querySelector('li[data-id]')){box.parentNode.removeChild(box);}
				}).catch(function(){b.disabled=false;});
			});
		})();
		</script>
		<?php
		echo self::noticeScript(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script, values through wp_json_encode()
	}

	/* ------------------------------------------------------------------ notices: collapse, dismiss, show again */

	/**
	 * 4.1.3: the engine notices can be dismissed per user. A dismissed notice stays hidden until what it lists changes
	 * (another filter is classic, a filter is switched, Classic mode is turned on again). The Filters screen header
	 * keeps one line with a button that shows it again (reopenLinks()), so Switch, Switch back and Classic mode stay
	 * one click away.
	 */
	private static function hiddenSig( $which ) {
		$h = get_user_meta( get_current_user_id(), self::META_HIDDEN, true );
		return ( is_array( $h ) && isset( $h[ $which ] ) ) ? (string) $h[ $which ] : '';
	}

	private static function isHidden( $which, $sig ) {
		$h = self::hiddenSig( $which );
		return '' !== $h && '' !== (string) $sig && hash_equals( $h, (string) $sig );
	}

	private static function setHidden( $which, $sig ) {
		$h = get_user_meta( get_current_user_id(), self::META_HIDDEN, true );
		$h = is_array( $h ) ? $h : array();
		if ( '' === (string) $sig ) {
			unset( $h[ $which ] );
		} else {
			$h[ $which ] = (string) $sig;
		}
		update_user_meta( get_current_user_id(), self::META_HIDDEN, $h );
	}

	/**
	 * What a notice lists right now, as a short signature. 'engine': the classic and the switched filters; 'review':
	 * the filters 4.0.0 switched on its own; 'classic_mode': Classic mode on. Empty when the notice has nothing to show.
	 *
	 * @since 4.1.3
	 */
	public static function noticeSig( $which ) {
		$classicMode = self::f4ClassicMode();
		switch ( $which ) {
			case 'classic_mode':
				return $classicMode ? 'on' : '';
			case 'review':
				$ids = $classicMode ? array() : array_map( 'intval', wp_list_pluck( self::autoSwitchedToReview(), 'id' ) );
				break;
			case 'engine':
				$ids = array();
				if ( ! $classicMode ) {
					foreach ( self::classicFilters() as $f ) {
						$ids[] = 'c' . (int) $f['id'];
					}
					foreach ( self::switchedFilters() as $f ) {
						$ids[] = 's' . (int) $f['id'];
					}
				}
				break;
			default:
				return '';
		}
		if ( ! $ids ) {
			return '';
		}
		sort( $ids );
		return substr( md5( implode( ',', $ids ) ), 0, 12 );
	}

	/**
	 * Filters screen header: one line for each engine notice this user dismissed that still has something to show,
	 * with a button that shows it again.
	 *
	 * @since 4.1.3
	 */
	public static function reopenLinks() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$lines = array();
		if ( self::f4ClassicMode() ) {
			if ( self::isHidden( 'classic_mode', 'on' ) ) {
				$lines['classic_mode'] = __( 'Classic mode is on.', 'woo-product-filter' );
			}
		} else {
			$sig = self::noticeSig( 'engine' );
			if ( self::isHidden( 'engine', $sig ) ) {
				$n = count( self::classicFilters() );
				/* translators: %d: number of filters */
				$lines['engine'] = $n ? sprintf( _n( '%d filter uses the classic engine.', '%d filters use the classic engine.', $n, 'woo-product-filter' ), $n ) : __( 'Filters moved to the 4.0 engine can be switched back.', 'woo-product-filter' );
			}
			$rsig = self::noticeSig( 'review' );
			if ( self::isHidden( 'review', $rsig ) ) {
				$n = count( self::autoSwitchedToReview() );
				/* translators: %d: number of filters */
				$lines['review'] = sprintf( _n( '%d filter was switched to 4.0 on update and works differently.', '%d filters were switched to 4.0 on update and work differently.', $n, 'woo-product-filter' ), $n );
			}
		}
		if ( ! $lines ) {
			return '';
		}
		$html = '';
		foreach ( $lines as $which => $text ) {
			$html .= '<p class="wbw-small wpf-engine-reopen" style="margin-top:4px">' . esc_html( $text ) . ' <button type="button" class="button-link" data-wpf-reopen="' . esc_attr( $which ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::AJAX ) ) . '">' . esc_html__( 'Show the notice', 'woo-product-filter' ) . '</button></p>';
		}
		return $html . self::noticeScript();
	}

	/**
	 * The "Show details" toggle of a notice: a button that opens the part with id $controls.
	 */
	private static function toggleButton( $controls, $open = false ) {
		$show = __( 'Show details', 'woo-product-filter' );
		$hide = __( 'Hide details', 'woo-product-filter' );
		return '<button type="button" class="button-link wpf-notice-toggle" data-wpf-toggle="1" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $controls ) . '" data-show="' . esc_attr( $show ) . '" data-hide="' . esc_attr( $hide ) . '">' . esc_html( $open ? $hide : $show ) . '</button>';
	}

	/**
	 * One script for every engine notice: Show / Hide details, the dismiss cross (WordPress adds it to
	 * .is-dismissible notices; this remembers it for the user), and "Show the notice" in the Filters header.
	 */
	private static function noticeScript() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		ob_start();
		?>
		<script>
		(function(){
			function post(el,data){var fd=new FormData();fd.append('action',<?php echo wp_json_encode( self::AJAX ); ?>);fd.append('_wpnonce',el.getAttribute('data-nonce'));for(var k in data){fd.append(k,data[k]);}return fetch(el.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();});}
			document.addEventListener('click',function(e){
				var t=e.target.closest('[data-wpf-toggle]');
				if(t){var box=document.getElementById(t.getAttribute('aria-controls'));if(box){var open=box.hidden;box.hidden=!open;t.setAttribute('aria-expanded',open?'true':'false');t.textContent=t.getAttribute(open?'data-hide':'data-show');}return;}
				var x=e.target.closest('.notice-dismiss');
				if(x){var n=x.closest('[data-wpf-notice]');if(n){post(n,{op:'dismiss',which:n.getAttribute('data-wpf-notice')});}return;}
				var r=e.target.closest('[data-wpf-reopen]');
				if(r){r.disabled=true;post(r,{op:'undismiss',which:r.getAttribute('data-wpf-reopen')}).then(function(){window.location.reload();},function(){r.disabled=false;});}
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The lines of one classic filter in the engine notice, in plain words: what works differently on 4.0 (settings
	 * the 4.0 engine drops or shows another way) and what is carried over. Settings shoppers see the same way on 4.0
	 * are left out. Block settings with the same name are grouped: "Hide empty choices (Color, Size)".
	 *
	 * @since 4.1.3
	 */
	private static function plainChanges( $a ) {
		$group = function ( $entries, $withNote ) {
			$out = array();
			foreach ( $entries as $e ) {
				$label = (string) $e['label'];
				$block = '';
				if ( isset( $e['block'] ) && preg_match( '/^(.*) \(([^()]*)\)$/', $label, $m ) ) {
					$label = $m[1];
					$block = $m[2];
				}
				$key = $label . ( $withNote ? '|' . $e['note'] : '' );
				if ( ! isset( $out[ $key ] ) ) {
					$out[ $key ] = array( 'label' => $label, 'note' => $withNote ? (string) $e['note'] : '', 'blocks' => array() );
				}
				if ( '' !== $block && ! in_array( $block, $out[ $key ]['blocks'], true ) ) {
					$out[ $key ]['blocks'][] = $block;
				}
			}
			$lines = array();
			foreach ( $out as $g ) {
				$line    = $g['label'] . ( $g['blocks'] ? ' (' . implode( ', ', $g['blocks'] ) . ')' : '' );
				$lines[] = '' !== $g['note'] ? $line . ': ' . $g['note'] : $line;
			}
			return $lines;
		};
		$kept = array();
		foreach ( $a['mapped'] as $m ) {
			if ( array_key_exists( 'changed', $m ) && ! $m['changed'] ) {
				continue; // shoppers see the same on 4.0 (look preset, short lists, defaults)
			}
			$kept[] = $m;
		}
		$diff = $group( $a['dropped'], true );
		if ( $a['css'] || $a['js'] ) {
			$diff[] = __( 'Custom CSS or JavaScript: written for the classic engine, so check it after the switch', 'woo-product-filter' );
		}
		if ( $a['addons'] && ! in_array( $a['placement'], array( 'sidebar', 'above', 'drawer' ), true ) ) {
			/* translators: %s: plugin names */
			$diff[] = sprintf( __( 'Page-builder product grids (%s): check them after the switch', 'woo-product-filter' ), implode( ', ', $a['addons'] ) );
		}
		return array( 'diff' => $diff, 'kept' => $group( $kept, false ) );
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( (string) $screen->id, 'wpf-' ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $tab && ! in_array( $tab, array( 'woofilters', 'overview', 'setup' ), true ) ) {
			return;
		}
		if ( self::f4ClassicMode() ) {
			if ( ! $tab || 'woofilters' === $tab ) {
				self::classicModeNotice();
			}
			return;
		}
		$classic  = self::classicFilters();
		$switched = self::switchedFilters();
		$auto     = get_transient( 'wpf_engine_autoswitch_notice' );
		if ( ! $classic && ! $switched && ! $auto ) {
			return;
		}
		// 4.1.3: dismissed by this user and nothing new to show.
		if ( ! $auto && self::isHidden( 'engine', self::noticeSig( 'engine' ) ) ) {
			return;
		}
		$nonce = wp_create_nonce( self::AJAX );
		echo '<div class="notice notice-info is-dismissible wpf-engine-notice" data-wpf-notice="engine" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( $nonce ) . '">';
		// 4.1.3: one line, always shown. The rest opens with "Show details".
		echo '<p>';
		if ( $classic ) {
			$n = count( $classic );
			/* translators: %d: number of filters */
			echo '<strong>' . esc_html( sprintf( _n( '%d filter uses the classic engine.', '%d filters use the classic engine.', $n, 'woo-product-filter' ), $n ) ) . '</strong> ';
			echo esc_html( _n( 'It works as before. The classic engine stays supported with no end date, so moving it to the 4.0 engine is up to you.', 'They work as before. The classic engine stays supported with no end date, so moving them to the 4.0 engine is up to you.', $n, 'woo-product-filter' ) ) . ' ';
		} elseif ( $switched ) {
			$n = count( $switched );
			/* translators: %d: number of filters */
			echo '<strong>' . esc_html( sprintf( _n( '%d filter was moved to the 4.0 engine.', '%d filters were moved to the 4.0 engine.', $n, 'woo-product-filter' ), $n ) ) . '</strong> ';
			echo esc_html( _n( 'Its classic version is kept, so you can switch it back.', 'Their classic versions are kept, so you can switch them back.', $n, 'woo-product-filter' ) ) . ' ';
		}
		echo self::toggleButton( 'wpfEngineDetails', (bool) $auto ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in toggleButton()
		if ( $auto ) {
			/* translators: %d: number of filters */
			echo '<p><strong>' . esc_html( sprintf( _n( '%d filter now runs the 4.0 engine.', '%d filters now run the 4.0 engine.', count( (array) $auto ), 'woo-product-filter' ), count( (array) $auto ) ) ) . '</strong> ' . esc_html__( 'They were switched automatically on update. Each one has a "Switch back" link below.', 'woo-product-filter' ) . '</p>';
			delete_transient( 'wpf_engine_autoswitch_notice' );
		}
		echo '<div id="wpfEngineDetails"' . ( $auto ? '' : ' hidden' ) . '>';
		// 4.1.3: Classic mode, offered wherever the classic and 4.0 choice is made, to sites that ran 3.x only.
		if ( self::f4ClassicAvailable() ) {
			$plan    = self::classicModePlan();
			$confirm = __( 'Keep the classic 3.x engine for the whole site? Every filter runs it, new filters are classic, and the 4.0 parts that run on their own stay off. Updates work as usual, and you can turn it off here later.', 'woo-product-filter' );
			if ( $plan['restore'] ) {
				/* translators: %s: filter names */
				$confirm .= "\n\n" . sprintf( __( 'Put back as they were before the switch to 4.0 (changes made since then are lost): %s', 'woo-product-filter' ), implode( ', ', $plan['restore'] ) );
			}
			if ( $plan['made4'] ) {
				/* translators: %s: filter names */
				$confirm .= "\n\n" . sprintf( __( 'Made with 4.0, these run the classic engine too, so check them on the shop: %s', 'woo-product-filter' ), implode( ', ', $plan['made4'] ) );
			}
			echo '<p class="wpf-classic-offer"><strong>' . esc_html__( 'Want every filter to stay on the classic engine?', 'woo-product-filter' ) . '</strong> ' . esc_html__( 'Classic mode keeps it for the whole site, new filters included, with normal updates.', 'woo-product-filter' ) . ' ';
			echo '<button type="button" class="button button-small" data-classic="on" data-confirm="' . esc_attr( $confirm ) . '">' . esc_html__( 'Turn on Classic mode', 'woo-product-filter' ) . '</button></p>';
		}
		if ( $classic ) {
			echo '<p>' . esc_html__( 'What moving each filter to 4.0 would change. Preview shows it on your shop first.', 'woo-product-filter' ) . '</p>';
			echo '<ul class="wpf-engine-list">';
			foreach ( $classic as $f ) {
				$c = self::plainChanges( self::analyze( $f ) );
				echo '<li data-id="' . (int) $f['id'] . '"><strong>' . esc_html( $f['title'] ) . '</strong> ';
				echo '<button type="button" class="button button-small" data-act="preview">' . esc_html__( 'Preview on 4.0', 'woo-product-filter' ) . '</button> ';
				echo '<button type="button" class="button button-small button-primary" data-act="switch">' . esc_html__( 'Switch to 4.0', 'woo-product-filter' ) . '</button>';
				if ( $c['diff'] ) {
					echo '<div class="wpf-engine-what">' . esc_html__( 'Works differently on 4.0:', 'woo-product-filter' ) . '</div><ul>';
					foreach ( $c['diff'] as $it ) {
						echo '<li>' . esc_html( $it ) . '</li>';
					}
					echo '</ul>';
				} else {
					echo '<div class="wpf-engine-what">' . esc_html__( 'Works the same on 4.0.', 'woo-product-filter' ) . '</div>';
				}
				if ( $c['kept'] ) {
					/* translators: %s: list of settings */
					echo '<div class="wpf-engine-what">' . esc_html( sprintf( __( 'Carried over: %s.', 'woo-product-filter' ), implode( '; ', $c['kept'] ) ) ) . '</div>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		// Filters the review notice lists keep their buttons there, unless this user dismissed it.
		$reviewIds = self::isHidden( 'review', self::noticeSig( 'review' ) ) ? array() : array_map( 'intval', wp_list_pluck( self::autoSwitchedToReview(), 'id' ) );
		$switched  = array_values( array_filter( $switched, function ( $f ) use ( $reviewIds ) { return ! in_array( (int) $f['id'], $reviewIds, true ); } ) );
		if ( $switched ) {
			echo '<p>' . esc_html__( 'Moved to 4.0, classic version kept:', 'woo-product-filter' ) . ' ';
			$links = array();
			foreach ( $switched as $f ) {
				$links[] = '<span data-id="' . (int) $f['id'] . '">' . esc_html( $f['title'] ) . ' <button type="button" class="button-link" data-act="revert">' . esc_html__( 'Switch back', 'woo-product-filter' ) . '</button></span>';
			}
			echo wp_kses_post( implode( ' · ', $links ) ) . '</p>';
		}
		echo '</div></div>';
		?>
		<style>.wpf-engine-notice .wpf-engine-list{margin:0 0 8px 1em}.wpf-engine-notice .wpf-engine-list>li{margin-bottom:10px}.wpf-engine-notice .wpf-engine-list ul{list-style:disc;margin:2px 0 4px 1.5em}.wpf-engine-what{color:#50575e;margin-top:4px}.wpf-notice-toggle{white-space:nowrap}</style>
		<script>
		(function(){
			var box=document.querySelector('.wpf-engine-notice');if(!box){return;}
			box.addEventListener('click',function(e){
				var b=e.target.closest('button[data-act]');if(!b||!b.closest('[data-id]')){return;}
				var id=b.closest('[data-id]').getAttribute('data-id'),act=b.getAttribute('data-act');
				if(act==='switch'&&!window.confirm(<?php echo wp_json_encode( __( 'Switch this filter to the 4.0 engine? A copy of the classic version is kept and "Switch back" restores it.', 'woo-product-filter' ) ); ?>)){return;}
				b.disabled=true;
				var fd=new FormData();fd.append('action',<?php echo wp_json_encode( self::AJAX ); ?>);fd.append('_wpnonce',box.getAttribute('data-nonce'));fd.append('op',act);fd.append('id',id);
				fetch(box.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();}).then(function(r){
					if(!r||!r.success){alert((r&&r.data&&r.data.message)||'Error');b.disabled=false;return;}
					if(act==='preview'){window.open(r.data.url,'_blank');b.disabled=false;return;}
					window.location.reload();
				}).catch(function(){b.disabled=false;});
			});
		})();
		</script>
		<?php
		self::classicModeScript( '.wpf-engine-notice' );
		echo self::noticeScript(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script, values through wp_json_encode()
	}

	public static function ajax() {
		check_ajax_referer( self::AJAX );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'woo-product-filter' ) ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		switch ( $op ) {
			case 'analyze':
				$f = self::filterOf( $id );
				if ( ! $f ) {
					wp_send_json_error( array( 'message' => __( 'Filter not found.', 'woo-product-filter' ) ), 404 );
				}
				wp_send_json_success( self::analyze( $f ) );
				break;
			case 'classic_on':
				if ( ! self::f4ClassicAvailable() ) {
					wp_send_json_error( array( 'message' => __( 'The classic engine is for sites that used Product Filter before 4.0.', 'woo-product-filter' ) ) );
				}
				wp_send_json_success( self::classicModeOn() );
				break;
			case 'classic_off':
				wp_send_json_success( self::classicModeOff() );
				break;
			case 'preview':
				if ( self::f4ClassicMode() ) {
					wp_send_json_error( array( 'message' => __( 'Classic mode is on for this site.', 'woo-product-filter' ) ) );
				}
				$url = self::previewUrl( $id );
				if ( ! $url ) {
					wp_send_json_error( array( 'message' => __( 'Preview is not available (the setup module is off).', 'woo-product-filter' ) ) );
				}
				wp_send_json_success( array( 'url' => $url ) );
				break;
			case 'switch':
				if ( self::f4ClassicMode() ) {
					wp_send_json_error( array( 'message' => __( 'Classic mode is on for this site.', 'woo-product-filter' ) ) );
				}
				$r = self::switchTo4( $id, 'manual' );
				if ( is_wp_error( $r ) ) {
					wp_send_json_error( array( 'message' => $r->get_error_message() ) );
				}
				wp_send_json_success( $r );
				break;
			case 'state':
				// Diagnostics for support: options the migration keeps, and the row head of one filter.
				$row = $id ? self::row( $id ) : null;
				wp_send_json_success(
					array(
						'version'   => WPF_VERSION,
						'auto_done' => get_option( self::OPT_AUTO ),
						'snap_ids'  => array_keys( (array) get_option( self::OPT_SNAP, array() ) ),
						'snap_info' => array_map( function ( $x ) { return array( 'when' => $x['when'], 'mode' => $x['mode'], 'raw_len' => strlen( (string) $x['raw'] ), 'raw_head' => substr( (string) $x['raw'], 0, 160 ) ); }, (array) get_option( self::OPT_SNAP, array() ) ),
						'log'       => array_slice( (array) get_option( self::OPT_LOG, array() ), -12 ),
						'last_err'  => get_option( 'wpf_engine_migration_last_error' ),
						'before_4'  => get_option( 'wpf_filters_before_4' ),
						'seen_4'    => get_option( 'wpf_filters_engine4_seen' ),
						'row'       => $row ? array( 'len' => strlen( (string) $row['setting_data'] ), 'head' => substr( (string) $row['setting_data'], 0, 400 ), 'engine' => WooBeWoo_PF_Frontend4::engine_of( (int) $id, woobewoo_pf_decode_settings( $row['setting_data'] ) ), 'keys' => count( (array) ( woobewoo_pf_decode_settings( $row['setting_data'] )['settings'] ?? array() ) ) ) : null,
					)
				);
				break;
			case 'dismiss':
			case 'undismiss':
				// 4.1.3: the cross on an engine notice, and "Show the notice" in the Filters header. Per user.
				$which = isset( $_POST['which'] ) ? sanitize_key( wp_unslash( $_POST['which'] ) ) : '';
				if ( ! in_array( $which, array( 'engine', 'review', 'classic_mode' ), true ) ) {
					wp_send_json_error( array( 'message' => 'Unknown notice' ), 400 );
				}
				self::setHidden( $which, 'dismiss' === $op ? self::noticeSig( $which ) : '' );
				wp_send_json_success( array( 'ok' => true ) );
				break;
			case 'keep4':
				$keep = array_map( 'intval', (array) get_option( self::OPT_KEEP4, array() ) );
				if ( $id && ! in_array( $id, $keep, true ) ) {
					$keep[] = $id;
					update_option( self::OPT_KEEP4, $keep, false );
				}
				wp_send_json_success( array( 'ok' => true ) );
				break;
			case 'revert':
				$r = self::revert( $id );
				if ( is_wp_error( $r ) ) {
					wp_send_json_error( array( 'message' => $r->get_error_message() ) );
				}
				wp_send_json_success( array( 'ok' => true ) );
				break;
			default:
				wp_send_json_error( array( 'message' => 'Unknown op' ), 400 );
		}
	}
}
