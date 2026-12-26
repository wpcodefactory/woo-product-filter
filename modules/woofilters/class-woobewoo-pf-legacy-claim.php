<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Legacy_Claim Class
 *
 * 4.1.4: settings that were Pro in 3.x, became free in 4.0 and moved back to Pro in 4.1.4 (chips, swatches, the phone
 * drawer, the Brand block and the others in features()). Without Pro the free plugin shows them greyed in the builder
 * and the shop falls back to the plain look; nothing in the free plugin runs them.
 *
 * A store whose filters show that a person on the store chose one of them gets one notice, on the plugin's own
 * screens only, with a free claim: a "Legacy features" license for Pro that turns them back on.
 *
 * Who sees it (all must hold, see candidates()):
 *  - Pro is not active, and the notice window (two releases) is open;
 *  - a filter that is live (not a draft, not switched off, placed or embedded somewhere published) has the setting on;
 *  - its version history scores 3 or more (score()): a save by a person switched it on (+3), the history was cut
 *    and the setting was already on in the oldest kept save made by a person (+2), the value differs from the 4.x
 *    default and a person made the first save (+2, never for settings that are on by default), a person edited the
 *    filter after the setup wizard (+1). A history written only by the wizard (user 0) never counts.
 * A store that held a 3.x Pro license (its key is still in the plugin options) is pointed to its own license instead.
 *
 * The claim sends data only after the owner clicks and confirms: the site address, the email shown in the notice,
 * the used settings, the plugin version and the score. readme.txt lists it under External services.
 *
 * @version 4.1.4
 * @since   4.1.4
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Legacy_Claim {

	const AJAX     = 'woobewoo_pf_legacy_claim';
	const OPT      = 'wpf_legacy_claim';          // what woobewoo.com answered: status, key, email, download_url, when.
	const META     = 'wpf_legacy_notice_hidden';  // per user: the notice signature dismissed.
	const ENDPOINT = 'https://woobewoo.com/wp-json/wbw-legacy/v1/claim';
	const UNTIL    = '4.2.1';                     // 4.2.0: the notice shows in 4.1.4 and 4.2.0, then it is gone (4.1.5 became 4.2.0).
	const MIN      = 3;                           // score needed.

	private static $booted = false;
	private static $cache  = null;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ), 6 );
	}

	/* ------------------------------------------------------------------ the moved settings */

	/**
	 * The settings that moved back to Pro: id => label, on( $s, $blocks ) test, on by default in 4.x.
	 * $s is the filter's settings array, $blocks its blocks (WooBeWoo_PF_Engine_Migration::blocksOf()).
	 */
	public static function features() {
		$isOn     = function ( $v ) {
			return ! empty( $v ) && '0' !== (string) $v && 'no' !== (string) $v;
		};
		$blockSet = function ( $blocks, $ids, $key, $test ) {
			foreach ( $blocks as $b ) {
				if ( $ids && ( empty( $b['id'] ) || ! in_array( $b['id'], $ids, true ) ) ) {
					continue;
				}
				$bs = isset( $b['settings'] ) && is_array( $b['settings'] ) ? $b['settings'] : array();
				if ( array_key_exists( $key, $bs ) && $test( $bs[ $key ] ) ) {
					return true;
				}
			}
			return false;
		};
		$hasBlock = function ( $blocks, $id ) {
			foreach ( $blocks as $b ) {
				if ( isset( $b['id'] ) && $id === $b['id'] ) {
					return true;
				}
			}
			return false;
		};
		// A block's look: the 3.x types (f_style, f_frontend_type, f_wbw_style) and the 4.0 builder's display_type.
		$styleIn  = function ( $blocks, $styles, $ids = array(), $skip = array() ) use ( $blockSet ) {
			if ( $skip ) {
				$blocks = array_filter( $blocks, function ( $b ) use ( $skip ) {
					return empty( $b['id'] ) || ! in_array( $b['id'], $skip, true );
				} );
			}
			foreach ( array( 'f_style', 'f_frontend_type', 'f_wbw_style', 'display_type' ) as $key ) {
				if ( $blockSet( $blocks, $ids, $key, function ( $v ) use ( $styles ) { return in_array( (string) $v, $styles, true ); } ) ) {
					return true;
				}
			}
			return false;
		};
		return array(
			'show_chips'    => array(
				'label'   => __( 'picked values as chips', 'woo-product-filter' ),
				'default' => true,
				'on'      => function ( $s ) use ( $isOn ) {
					return ( isset( $s['show_chips'] ) && $isOn( $s['show_chips'] ) ) || ( isset( $s['display_selected_params'] ) && $isOn( $s['display_selected_params'] ) );
				},
			),
			'mobile_drawer' => array(
				'label'   => __( 'the phone drawer', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s ) use ( $isOn ) {
					return ( isset( $s['mobile_drawer'] ) && $isOn( $s['mobile_drawer'] ) ) || ( isset( $s['mobile_drawer_always'] ) && $isOn( $s['mobile_drawer_always'] ) ) || ( isset( $s['wbw_placement'] ) && 'drawer' === $s['wbw_placement'] );
				},
			),
			'looks'         => array(
				'label'   => __( 'swatches, chips and squares', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $styleIn ) {
					// The filter wide look preset (wbw_style chips / swatches) or a block's own look.
					return ( isset( $s['wbw_style'] ) && in_array( (string) $s['wbw_style'], array( 'chips', 'swatches' ), true ) ) || $styleIn( $blocks, array( 'swatches', 'chips', 'squares', 'colors', 'buttons', 'text' ) );
				},
			),
			'toggle'        => array(
				'label'   => __( 'the toggle look', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $styleIn ) {
					// On sale and Featured were always a toggle in 4.0 (nobody chose it): only a chosen toggle counts.
					return $styleIn( $blocks, array( 'toggle' ), array(), array( 'wpfOnSale', 'wpfFeatured' ) );
				},
			),
			'brand'         => array(
				'label'   => __( 'the Brand block', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $hasBlock ) {
					return $hasBlock( $blocks, 'wpfBrand' );
				},
			),
			'tree'          => array(
				'label'   => __( 'the collapsible category tree', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $blockSet, $isOn ) {
					return $blockSet( $blocks, array( 'wpfCategory', 'wpfPerfectBrand' ), 'f_multi_collapsible', $isOn );
				},
			),
			'finder'        => array(
				'label'   => __( 'the step by step finder', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s ) {
					return ! empty( $s['finder']['enabled'] );
				},
			),
			'accordion'     => array(
				'label'   => __( 'one block open at a time', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s ) {
					// 4.x: "Blocks on phones: Folded, one open at a time" (mobile_overrides[layout]); Classic: only_one_filter_open.
					$mo = isset( $s['mobile_overrides'] ) && is_array( $s['mobile_overrides'] ) ? $s['mobile_overrides'] : array();
					return ( ! empty( $mo['enabled'] ) && ( ! isset( $mo['layout'] ) || '' === $mo['layout'] || 'accordion' === $mo['layout'] ) ) || ! empty( $s['only_one_filter_open'] );
				},
			),
			'variations'    => array(
				'label'   => __( 'variations shown as their own products', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s ) use ( $isOn ) {
					return isset( $s['variations_as_products'] ) && $isOn( $s['variations_as_products'] );
				},
			),
			'loader'        => array(
				'label'   => __( 'the loader icon and color', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s ) {
					$name  = isset( $s['filter_loader_icon_name'] ) ? (string) $s['filter_loader_icon_name'] : '';
					$color = isset( $s['filter_loader_icon_color'] ) ? strtolower( (string) $s['filter_loader_icon_color'] ) : '';
					return ( '' !== $name && 'default' !== $name ) || ( '' !== $color && '#000000' !== $color && 'black' !== $color );
				},
			),
			'sort'          => array(
				'label'   => __( 'the starting sort', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $blockSet ) {
					$set = function ( $v ) {
						return '' !== trim( (string) $v ) && 'default' !== (string) $v;
					};
					return $blockSet( $blocks, array( 'wpfSortBy' ), 'f_default_sortby', $set ) || $blockSet( $blocks, array( 'wpfSortBy' ), 'f_hidden_sortby', $set );
				},
			),
			'images'        => array(
				'label'   => __( 'category and brand pictures', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $blockSet, $isOn ) {
					return $blockSet( $blocks, array( 'wpfCategory', 'wpfPerfectBrand' ), 'f_show_images', $isOn );
				},
			),
			'per_page'      => array(
				'label'   => __( 'the products per page block', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $hasBlock ) {
					return $hasBlock( $blocks, 'wpfPerPage' );
				},
			),
			'mul_dropdown'  => array(
				'label'   => __( 'the multiple dropdown on Category and Author', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $styleIn ) {
					return $styleIn( $blocks, array( 'mul_dropdown' ), array( 'wpfCategory', 'wpfAuthor' ) );
				},
			),
			'drop_search'   => array(
				'label'   => __( 'the search box in the Category dropdown', 'woo-product-filter' ),
				'default' => false,
				'on'      => function ( $s, $blocks ) use ( $blockSet, $isOn ) {
					return $blockSet( $blocks, array( 'wpfCategory', 'wpfAuthor' ), 'f_dropdown_search', $isOn );
				},
			),
		);
	}

	/**
	 * Settings of one stored filter row value (setting_data): the settings array and its blocks.
	 */
	private static function parse( $settingData ) {
		$d = woobewoo_pf_decode_settings( $settingData );
		$s = isset( $d['settings'] ) && is_array( $d['settings'] ) ? $d['settings'] : array();
		return array( $s, class_exists( 'WooBeWoo_PF_Engine_Migration' ) ? WooBeWoo_PF_Engine_Migration::blocksOf( $s ) : array() );
	}

	/**
	 * Which moved settings are on in a settings array (id => true).
	 */
	public static function onIn( $s, $blocks ) {
		$out = array();
		foreach ( self::features() as $id => $f ) {
			if ( call_user_func( $f['on'], $s, $blocks ) ) {
				$out[ $id ] = true;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ is the filter live? */

	/**
	 * Live: has blocks, not a draft, not switched off, not paused, and placed by the plugin (shop or category pages)
	 * or embedded (shortcode, block, widget, page builder) in something published.
	 */
	public static function isLive( $id, $s, $blocks ) {
		if ( empty( $blocks ) || ! empty( $s['wbw_draft'] ) || ! empty( $s['wbw_off'] ) ) {
			return false;
		}
		$place = isset( $s['wbw_placement'] ) ? (string) $s['wbw_placement'] : '';
		if ( '' !== $place && 'shortcode' !== $place && empty( $s['wbw_paused_by'] ) ) {
			return true;
		}
		return self::isEmbedded( (int) $id );
	}

	/**
	 * The filter's shortcode, block, widget or a page builder element in published content.
	 */
	private static function isEmbedded( $id ) {
		if ( $id <= 0 ) {
			return false;
		}
		$embedded = self::embeddedIds();
		return isset( $embedded[ $id ] );
	}

	/**
	 * Filter ids found in published posts (shortcode attribute id, block attribute filterId, builder data) and in
	 * widget options. One scan per request.
	 */
	private static function embeddedIds() {
		static $ids = null;
		if ( null !== $ids ) {
			return $ids;
		}
		global $wpdb;
		$ids  = array();
		$like = '%' . $wpdb->esc_like( WPF_SHORTCODE ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one admin-side scan, cached for the request.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item') AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) LIMIT 500", $like, '%woobewoo/product-filter%', '%wpf_product_filter%' ) );
		$meta = $wpdb->get_col( $wpdb->prepare( "SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_status = 'publish' AND pm.meta_key IN ('_elementor_data','_bricks_page_content_2','_breakdance_data','_fl_builder_data') AND ( pm.meta_value LIKE %s OR pm.meta_value LIKE %s ) LIMIT 500", '%wpf%', '%woobewoo%' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( array_merge( (array) $rows, (array) $meta ) as $text ) {
			$text = (string) $text;
			if ( preg_match_all( '/\[(?:' . preg_quote( WPF_SHORTCODE, '/' ) . '|wpf_product_filter|fusion_wpf_product_filter)\b[^\]]*?\bid\s*=\s*["\']?(\d+)/i', $text, $m ) ) {
				foreach ( $m[1] as $x ) {
					$ids[ (int) $x ] = true;
				}
			}
			if ( preg_match_all( '/"filter_?[iI]d"\s*:\s*"?(\d+)/', $text, $m ) ) {
				foreach ( $m[1] as $x ) {
					$ids[ (int) $x ] = true;
				}
			}
		}
		foreach ( (array) get_option( 'widget_wpfwoofilterswidget', array() ) as $w ) {
			if ( is_array( $w ) && ! empty( $w['id'] ) ) {
				$ids[ (int) $w['id'] ] = true;
			}
		}
		foreach ( (array) get_option( 'widget_block', array() ) as $w ) {
			if ( is_array( $w ) && ! empty( $w['content'] ) && preg_match_all( '/(?:woobewoo\/product-filter[^>]*"filterId"\s*:\s*(\d+)|\[' . preg_quote( WPF_SHORTCODE, '/' ) . '\b[^\]]*?\bid\s*=\s*["\']?(\d+))/i', (string) $w['content'], $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $mm ) {
					$x = ! empty( $mm[1] ) ? $mm[1] : ( isset( $mm[2] ) ? $mm[2] : 0 );
					$ids[ (int) $x ] = true;
				}
			}
		}
		return $ids;
	}

	/* ------------------------------------------------------------------ evidence score */

	/**
	 * Score of one moved setting on one filter, from its version history (oldest first).
	 *
	 * @param array  $rows    versions: user_id, setting_data (oldest first, at most 30).
	 * @param string $feature id from features().
	 * @param bool   $cut     the history was pruned (30 kept).
	 */
	public static function score( $rows, $feature, $cut, $filterId = 0 ) {
		$features = self::features();
		if ( empty( $rows ) || ! isset( $features[ $feature ] ) ) {
			return 0;
		}
		$f      = $features[ $feature ];
		$states = array();
		$people = false;
		$rows   = array_values( $rows );
		foreach ( $rows as $i => $row ) {
			list( $s, $blocks ) = self::parse( $row['setting_data'] );
			$user = (int) $row['user_id'];
			// Before 4.1.4 the smart setup's copy carried the user who clicked Publish: its first copy counts as the setup's
			// when it is the filter the setup made last, or when it looks like one (placement and look preset in the very
			// first copy, which a filter made in the builder starts without).
			if ( 0 === $i && ! $cut && $user > 0 && ( self::setupFilterId() === (int) $filterId || ( ! empty( $s['wbw_placement'] ) && ! empty( $s['wbw_style'] ) && ! empty( $blocks ) ) ) ) {
				$user = 0;
			}
			$states[ $i ] = array(
				'on'   => (bool) call_user_func( $f['on'], $s, $blocks ),
				'user' => $user,
				'sig'  => self::valueSig( $feature, $s, $blocks ),
			);
			if ( $states[ $i ]['user'] > 0 ) {
				$people = true;
			}
		}
		if ( ! $people ) {
			return 0; // Every save came from the setup wizard.
		}
		$score = 0;
		// +3: a person's save switched it on or changed its value.
		$n = count( $states );
		for ( $i = 1; $i < $n; $i++ ) {
			if ( $states[ $i ]['user'] > 0 && $states[ $i ]['on'] && ( ! $states[ $i - 1 ]['on'] || $states[ $i ]['sig'] !== $states[ $i - 1 ]['sig'] ) ) {
				$score += 3;
				break;
			}
		}
		// +2: history cut at 30, already on in the oldest kept save, made by a person (never for settings on by default:
		// chips are on in every 4.0 filter without anyone choosing them).
		if ( $cut && empty( $f['default'] ) && $states[0]['on'] && $states[0]['user'] > 0 ) {
			$score += 2;
		}
		// +2: differs from the 4.x default, and a person made the first save (never for settings on by default).
		if ( empty( $f['default'] ) && ! $cut && $states[0]['user'] > 0 && $states[ $n - 1 ]['on'] ) {
			$score += 2;
		}
		// +1: a person edited the filter after the wizard.
		for ( $i = 1; $i < $n; $i++ ) {
			if ( $states[ $i ]['user'] > 0 ) {
				$score += 1;
				break;
			}
		}
		return $score;
	}

	/**
	 * The filter the smart setup made last (its state option), or 0.
	 */
	private static function setupFilterId() {
		$state = get_option( 'wpf_setup_state' );
		return is_array( $state ) && ! empty( $state['filter_id'] ) ? (int) $state['filter_id'] : 0;
	}

	/**
	 * A short signature of the setting's value, to tell "changed its value" apart from "kept it".
	 */
	private static function valueSig( $feature, $s, $blocks ) {
		$keys = array( 'show_chips', 'display_selected_params', 'mobile_drawer', 'mobile_drawer_always', 'wbw_placement', 'wbw_style', 'mobile_overrides', 'only_one_filter_open', 'variations_as_products', 'filter_loader_icon_name', 'filter_loader_icon_color' );
		$v    = array();
		foreach ( $keys as $k ) {
			if ( isset( $s[ $k ] ) ) {
				$v[ $k ] = $s[ $k ];
			}
		}
		if ( isset( $s['finder'] ) ) {
			$v['finder'] = $s['finder'];
		}
		foreach ( $blocks as $b ) {
			$bs  = isset( $b['settings'] ) && is_array( $b['settings'] ) ? $b['settings'] : array();
			$one = array( 'id' => isset( $b['id'] ) ? $b['id'] : '' );
			foreach ( array( 'f_style', 'f_frontend_type', 'f_wbw_style', 'display_type', 'f_multi_collapsible', 'f_default_sortby', 'f_hidden_sortby', 'f_show_images', 'f_dropdown_search' ) as $k ) {
				if ( isset( $bs[ $k ] ) ) {
					$one[ $k ] = $bs[ $k ];
				}
			}
			$v['b'][] = $one;
		}
		return md5( wp_json_encode( array( $feature, $v ) ) );
	}

	/* ------------------------------------------------------------------ who gets the notice */

	// History keeps this many copies per filter; the versions model loads lazily, so it is required here.
	private static function keep() {
		if ( ! class_exists( 'WooBeWoo_PF_Versions_Model', false ) ) {
			$module = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' );
			if ( $module && method_exists( $module, 'getModel' ) ) {
				$module->getModel( 'versions' );
			}
		}
		return class_exists( 'WooBeWoo_PF_Versions_Model', false ) ? (int) WooBeWoo_PF_Versions_Model::KEEP : 30;
	}

	public static function windowOpen() {
		return version_compare( preg_replace( '/-.*$/', '', (string) WPF_VERSION ), self::UNTIL, '<' );
	}

	public static function proActive() {
		return class_exists( 'WooBeWoo_PF_Frame' ) && WooBeWoo_PF_Frame::_()->isPro();
	}

	/**
	 * The store held a Pro license in 3.x: Pro's license key is still in the plugin options (Pro saves it there).
	 */
	public static function hadProLicense() {
		$options = WooBeWoo_PF_Frame::_()->getModule( 'options' );
		$key     = $options ? $options->get( 'license_key' ) : '';
		return ! empty( $key );
	}

	/**
	 * Used moved settings: feature id => array( label, score, filters => [ id => title ] ). Only scores >= MIN.
	 */
	public static function candidates() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		self::$cache = array();
		if ( ! WooBeWoo_PF_Db::exist( '@__filter_versions' ) ) {
			return self::$cache;
		}
		$features = self::features();
		$filters  = WooBeWoo_PF_Db::get( 'SELECT id, title, setting_data FROM `@__filters`', 'all', ARRAY_A );
		foreach ( (array) $filters as $row ) {
			list( $s, $blocks ) = self::parse( $row['setting_data'] );
			$on = self::onIn( $s, $blocks );
			if ( ! $on || ! self::isLive( (int) $row['id'], $s, $blocks ) ) {
				continue;
			}
			$rows = WooBeWoo_PF_Db::get( 'SELECT user_id, setting_data FROM `@__filter_versions` WHERE filter_id = %d ORDER BY id ASC LIMIT 30', 'all', ARRAY_A, array( (int) $row['id'] ) );
			$cut  = count( (array) $rows ) >= self::keep();
			foreach ( array_keys( $on ) as $fid ) {
				$score = self::score( (array) $rows, $fid, $cut, (int) $row['id'] );
				if ( $score < self::MIN ) {
					continue;
				}
				if ( ! isset( self::$cache[ $fid ] ) ) {
					self::$cache[ $fid ] = array(
						'label'   => $features[ $fid ]['label'],
						'score'   => 0,
						'filters' => array(),
					);
				}
				self::$cache[ $fid ]['score']                    = max( self::$cache[ $fid ]['score'], $score );
				self::$cache[ $fid ]['filters'][ (int) $row['id'] ] = '' !== trim( (string) $row['title'] ) ? (string) $row['title'] : '#' . (int) $row['id'];
			}
		}
		return self::$cache;
	}

	private static function sig( $cands ) {
		return md5( implode( ',', array_keys( $cands ) ) );
	}

	/* ------------------------------------------------------------------ notice */

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) || self::proActive() || ! self::windowOpen() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( (string) $screen->id, 'wpf-' ) ) {
			return;
		}
		$claim = get_option( self::OPT );
		$cands = self::candidates();
		if ( ! $cands && ! is_array( $claim ) ) {
			return;
		}
		$sig = is_array( $claim ) && ! empty( $claim['status'] ) ? 'claimed-' . $claim['status'] : self::sig( $cands );
		if ( get_user_meta( get_current_user_id(), self::META, true ) === $sig ) {
			return;
		}
		$labels = array();
		foreach ( $cands as $c ) {
			$labels[] = $c['label'];
		}
		$nonce = wp_create_nonce( self::AJAX );
		echo '<div class="notice notice-info is-dismissible wpf-legacy-claim" data-sig="' . esc_attr( $sig ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( $nonce ) . '">';
		if ( is_array( $claim ) && 'issued' === ( isset( $claim['status'] ) ? $claim['status'] : '' ) ) {
			echo '<p><strong>' . esc_html__( 'Your free Legacy features license is ready.', 'woo-product-filter' ) . '</strong> ';
			echo esc_html__( 'Download Product Filter Pro and activate it next to this plugin. Pro uses this license on its own and turns those settings back on.', 'woo-product-filter' ) . '</p>';
			if ( ! empty( $claim['download_url'] ) ) {
				echo '<p><a class="button button-primary" href="' . esc_url( $claim['download_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Download Product Filter Pro', 'woo-product-filter' ) . '</a></p>';
			}
			echo '</div>';
			self::script();
			return;
		}
		if ( is_array( $claim ) && 'sent_by_email' === ( isset( $claim['status'] ) ? $claim['status'] : '' ) ) {
			/* translators: %s: email address */
			echo '<p><strong>' . esc_html__( 'Check your email.', 'woo-product-filter' ) . '</strong> ' . esc_html( sprintf( __( 'We sent the free Legacy features license and the Pro download to %s.', 'woo-product-filter' ), isset( $claim['email'] ) ? $claim['email'] : '' ) ) . '</p></div>';
			self::script();
			return;
		}
		if ( ! $cands ) {
			echo '</div>';
			return;
		}
		/* translators: %s: list of settings, such as "picked values as chips, the phone drawer" */
		echo '<p><strong>' . esc_html( sprintf( __( 'Your filters use settings that moved to Product Filter Pro in 4.1.4: %s.', 'woo-product-filter' ), implode( ', ', $labels ) ) ) . '</strong> ';
		echo esc_html__( 'They were Pro before 4.0. Without Pro your shop shows the plain look for now.', 'woo-product-filter' ) . '</p>';
		if ( self::hadProLicense() ) {
			echo '<p>' . esc_html__( 'Your Pro license from 3.x covers them: renew it, then update and activate Product Filter Pro.', 'woo-product-filter' ) . ' <a class="button" href="' . esc_url( 'https://woobewoo.com/my-account/?utm_source=plugin&utm_medium=notice&utm_campaign=legacy' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Renew my license', 'woo-product-filter' ) . '</a></p>';
			echo '</div>';
			self::script();
			return;
		}
		$email = (string) get_option( 'admin_email' );
		echo '<p>' . esc_html__( 'Because your store used them, you can have them back free of charge: a free license for Pro that turns these settings on again.', 'woo-product-filter' ) . ' ';
		echo '<button type="button" class="button button-primary" data-step="ask">' . esc_html__( 'Claim them free', 'woo-product-filter' ) . '</button></p>';
		echo '<div class="wpf-legacy-confirm" hidden><p>';
		/* translators: %s: site address */
		echo esc_html( sprintf( __( 'To make the license, we send this site\'s address (%s), the email below, the settings listed above, the plugin version and how sure we are they were used to woobewoo.com.', 'woo-product-filter' ), home_url() ) ) . '</p>';
		echo '<p><label>' . esc_html__( 'Email for the license', 'woo-product-filter' ) . ' <input type="email" class="regular-text" name="wpf_legacy_email" value="' . esc_attr( $email ) . '"></label> ';
		echo '<button type="button" class="button button-primary" data-step="send">' . esc_html__( 'Send and claim', 'woo-product-filter' ) . '</button> ';
		echo '<button type="button" class="button-link" data-step="cancel">' . esc_html__( 'Cancel', 'woo-product-filter' ) . '</button></p>';
		echo '<p class="wpf-legacy-msg" role="status"></p></div></div>';
		self::script();
	}

	private static function script() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
		<script>
		(function(){
			var box=document.querySelector('.wpf-legacy-claim');if(!box){return;}
			function post(data){var fd=new FormData();fd.append('action',<?php echo wp_json_encode( self::AJAX ); ?>);fd.append('_wpnonce',box.getAttribute('data-nonce'));Object.keys(data).forEach(function(k){fd.append(k,data[k]);});return fetch(box.getAttribute('data-ajax'),{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();});}
			box.addEventListener('click',function(e){
				if(e.target.closest('.notice-dismiss')){post({op:'dismiss',sig:box.getAttribute('data-sig')});return;}
				var b=e.target.closest('button[data-step]');if(!b){return;}
				var conf=box.querySelector('.wpf-legacy-confirm'),msg=box.querySelector('.wpf-legacy-msg'),step=b.getAttribute('data-step');
				if(step==='ask'){conf.hidden=false;b.hidden=true;return;}
				if(step==='cancel'){conf.hidden=true;box.querySelector('[data-step="ask"]').hidden=false;return;}
				if(step==='send'){
					b.disabled=true;msg.textContent=<?php echo wp_json_encode( __( 'Sending...', 'woo-product-filter' ) ); ?>;
					post({op:'claim',email:box.querySelector('input[name="wpf_legacy_email"]').value}).then(function(r){
						if(r&&r.success){window.location.reload();return;}
						msg.textContent=(r&&r.data&&r.data.message)||<?php echo wp_json_encode( __( 'The claim did not go through. Please try again later.', 'woo-product-filter' ) ); ?>;b.disabled=false;
					}).catch(function(){msg.textContent=<?php echo wp_json_encode( __( 'Could not reach woobewoo.com. Please try again later.', 'woo-product-filter' ) ); ?>;b.disabled=false;});
				}
			});
		})();
		</script>
		<?php
	}

	/* ------------------------------------------------------------------ AJAX */

	public static function ajax() {
		check_ajax_referer( self::AJAX );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'woo-product-filter' ) ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'dismiss' === $op ) {
			$sig = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
			update_user_meta( get_current_user_id(), self::META, $sig );
			wp_send_json_success( array( 'ok' => true ) );
		}
		if ( 'claim' !== $op ) {
			wp_send_json_error( array( 'message' => 'Unknown op' ), 400 );
		}
		if ( self::proActive() ) {
			wp_send_json_error( array( 'message' => __( 'Product Filter Pro is already active on this site.', 'woo-product-filter' ) ) );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'woo-product-filter' ) ) );
		}
		$cands = self::candidates();
		if ( ! $cands || self::hadProLicense() ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to claim on this site.', 'woo-product-filter' ) ) );
		}
		$score = 0;
		foreach ( $cands as $c ) {
			$score = max( $score, (int) $c['score'] );
		}
		$res = wp_remote_post(
			apply_filters( 'woobewoo_pf_legacy_claim_endpoint', self::ENDPOINT ),
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'site_url'       => home_url(),
						'admin_email'    => $email,
						'features'       => array_keys( $cands ),
						'plugin_version' => WPF_VERSION,
						'score'          => $score,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not reach woobewoo.com. Please try again later.', 'woo-product-filter' ) ) );
		}
		// woobewoo.com answers 200 with status "issued" or "sent_by_email"; errors are { ok: false, error, ... }.
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$data = is_array( $data ) ? $data : array();
		$st   = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : '';
		$err  = isset( $data['error'] ) ? sanitize_key( (string) $data['error'] ) : '';
		if ( 409 === $code || 'site_claimed_other_email' === $err ) {
			$masked = isset( $data['email'] ) ? sanitize_text_field( (string) $data['email'] ) : '';
			/* translators: %s: masked email address */
			wp_send_json_error( array( 'message' => $masked ? sprintf( __( 'This site was already claimed with another email (%s). Please check that inbox.', 'woo-product-filter' ), $masked ) : __( 'This site was already claimed with another email. Please check that inbox.', 'woo-product-filter' ) ) );
		}
		if ( 429 === $code || 'rate_limited' === $err ) {
			$mins = isset( $data['retry_after'] ) ? max( 1, (int) ceil( (int) $data['retry_after'] / 60 ) ) : 60;
			/* translators: %d: minutes */
			wp_send_json_error( array( 'message' => sprintf( _n( 'Too many tries. Please try again in %d minute.', 'Too many tries. Please try again in %d minutes.', $mins, 'woo-product-filter' ), $mins ) ) );
		}
		if ( 400 === $code ) {
			$field = isset( $data['field'] ) ? sanitize_key( (string) $data['field'] ) : '';
			if ( 'admin_email' === $field ) {
				wp_send_json_error( array( 'message' => __( 'woobewoo.com could not use this email address. Please enter another one.', 'woo-product-filter' ) ) );
			}
			if ( 'site_url' === $field ) {
				wp_send_json_error( array( 'message' => __( 'woobewoo.com could not use this site address. Please contact us.', 'woo-product-filter' ) ) );
			}
		}
		if ( $code >= 200 && $code < 300 && 'issued' === $st && ! empty( $data['key'] ) ) {
			update_option(
				self::OPT,
				array(
					'status'       => 'issued',
					'key'          => sanitize_text_field( (string) $data['key'] ),
					'email'        => sanitize_email( (string) ( isset( $data['email'] ) ? $data['email'] : $email ) ),
					'download_url' => isset( $data['download_url'] ) ? esc_url_raw( (string) $data['download_url'] ) : '',
					'features'     => array_keys( $cands ),
					'when'         => time(),
				),
				false
			);
			wp_send_json_success( array( 'status' => 'issued' ) );
		}
		if ( $code >= 200 && $code < 300 && 'sent_by_email' === $st ) {
			update_option(
				self::OPT,
				array(
					'status'   => 'sent_by_email',
					'email'    => $email,
					'features' => array_keys( $cands ),
					'when'     => time(),
				),
				false
			);
			wp_send_json_success( array( 'status' => 'sent_by_email' ) );
		}
		if ( $code >= 500 ) {
			wp_send_json_error( array( 'message' => __( 'woobewoo.com could not make the license right now. Please try again later.', 'woo-product-filter' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'The claim did not go through. Please contact us and we will send the license.', 'woo-product-filter' ) ) );
	}
}
