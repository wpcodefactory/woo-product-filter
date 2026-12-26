<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Query Class
 *
 * The URL contract of the 4.0 storefront, shared with the platform module (pretty paths) and the admin UI.
 *
 * Canonical query vars:
 *   wpf_<block_key>=<slug>,<slug>   terms (block_key = attribute slug without pa_, or category|tag|brand|author)
 *   wpf_price=<min>-<max>           price in the active currency
 *   wpf_stock=in|out|backorder
 *   wpf_sale=1  wpf_featured=1  wpf_rating=<min>  wpf_sort=<key>  wpf_page=<n>  wpf_q=<text>
 *   wpf_<meta_key>=<min>-<max>      numeric custom field
 *   wpf_cf_<key>=<text>             a "Custom field text" search block; wpf_q2, wpf_q3 a second / third search box
 *   wpf_<key>=<value>,<value>       a block registered with WooBeWoo_PF_Blocks (its own `parse` may read it differently)
 * Legacy 3.x vars (wpf_filter_<slug>, wpf_filter_cat_0, product_tag_0, wpf_min_price, wpf_max_price, pr_stock,
 * pr_onsale, pr_featured, pr_rating, pr_author, wpf_orderby / wpf_order, wpf_search) are still accepted.
 *
 * Usage:
 *   $q = WooBeWoo_PF_Query::from_request();            // current request ($_GET + parse_request query vars)
 *   $q = WooBeWoo_PF_Query::from_params( $array );      // any array of query vars (canonical or legacy)
 *   $vars = WooBeWoo_PF_Query::to_params( $q );         // canonical query vars array
 *   $url  = $q->to_url( $base );                       // filtered through `woobewoo_pf_filter_url` for pretty paths
 *
 * @version 4.1.4
 * @since   4.0.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Query {

	/** @var array block_key => array of slugs */
	public $terms = array();
	/** @var array|null array( min|null, max|null ) */
	public $price = null;
	/** @var string|null in|out|backorder */
	public $stock = null;
	public $sale     = false;
	public $featured = false;
	/** @var int|null */
	public $rating = null;
	/** @var string|null */
	public $sort = null;
	public $page = 1;
	public $q    = '';
	/** @var array meta_key => array( min|null, max|null ) */
	public $meta = array();
	/** @var array text block key (cf_<key>, q2 …) => typed text */
	public $text = array();
	/**
	 * Values of registered blocks (WooBeWoo_PF_Blocks): block key => whatever the block's `parse` stored, a list of
	 * strings by default. Part of params(), hash(), is_empty() and has_filters().
	 *
	 * @since 4.0.0
	 * @var array
	 */
	public $extra = array();
	/** @var array key => 'and'|'or': the logic inside a block fixed by the link (3.x names: "," means AND, "|" means OR). @since 4.1.0 */
	public $logic = array();
	/** @var array facet key => 3.x selections by block position (n, slugs, children, logic), until the engine hands them to its blocks. @since 4.1.0 */
	public $legacy = array();
	/** @var array key => bool: a picked parent also finds its children, fixed by the link (3.x "_list" names: no). @since 4.1.0 */
	public $children = array();

	const RESERVED = array( 'price', 'stock', 'sale', 'featured', 'rating', 'sort', 'page', 'q' );
	const FIXED    = array(
		'category' => 'product_cat',
		'tag'      => 'product_tag',
		'brand'    => 'product_brand',
	);
	const SORTS    = array( 'default', 'popularity', 'rating', 'date', 'date-asc', 'price', 'price-desc', 'rand', 'title', 'title-desc', 'sku', 'sku-desc' );

	/* ------------------------------------------------------------------ parsing */

	/**
	 * Query from the current request: $_GET merged with the query vars the platform set at parse_request.
	 */
	public static function from_request( $source = null ) {
		if ( null === $source ) {
			$source = array();
			if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && ! empty( $GLOBALS['wp']->query_vars ) ) {
				foreach ( (array) $GLOBALS['wp']->query_vars as $k => $v ) {
					if ( 0 === strpos( $k, 'wpf_' ) || 0 === strpos( $k, 'pr_' ) || 0 === strpos( $k, 'product_tag_' ) ) {
						$source[ $k ] = $v;
					}
				}
			}
			if ( isset( $_GET ) && is_array( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				foreach ( wp_unslash( $_GET ) as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$source[ $k ] = $v;
				}
			}
			if ( isset( $GLOBALS['wp_query'] ) && is_object( $GLOBALS['wp_query'] ) && empty( $source['wpf_page'] ) ) {
				$paged = (int) $GLOBALS['wp_query']->get( 'paged' );
				if ( $paged > 1 ) {
					$source['wpf_page'] = $paged;
				}
			}
		}
		return self::from_params( $source );
	}

	/**
	 * Query from an array of query vars (canonical and legacy names, values as strings or arrays).
	 */
	public static function from_params( $vars ) {
		$q = new self();
		if ( ! is_array( $vars ) ) {
			return $q;
		}
		foreach ( $vars as $key => $raw ) {
			$key = (string) $key;
			if ( is_array( $raw ) ) {
				$raw = implode( ',', array_map( 'strval', array_filter( $raw, 'is_scalar' ) ) ); // 4.2.0: a nested array (a[b][c]=1) raised a PHP warning
			} elseif ( ! is_scalar( $raw ) ) {
				continue;
			}
			// 4.0.1: no square brackets in visitor values, so text printed back by the filter (chips, search box, data
			// attributes) is never read as a shortcode when a block's output goes through the_content. Entity encoding
			// would not hold: core's unescape_invalid_shortcodes() and wp_kses() turn entities back into "[".
			// 4.1.4: in any form, character references included (no_brackets()).
			$raw = trim( self::no_brackets( $raw ) );
			if ( '' === $raw ) {
				continue;
			}
			// Legacy 3.x names first.
			// 4.0.1: also wpf_filter_cat_list_<n> (3.x category blocks shown as a list), ids or slugs.
			// 4.1.0: the number is the block's position in the filter (3.x names each block); "_list" means the term itself.
			if ( preg_match( '/^wpf_filter_cat(_list)?(?:_(\d+))?s?$/', $key, $m ) ) {
				$q->add_legacy( 'category', self::ids_or_slugs_to_slugs( $raw, 'product_cat' ), self::position( $m, 2 ), empty( $m[1] ), $raw );
				continue;
			}
			if ( preg_match( '/^product_tag(?:_(\d+))?$/', $key, $m ) ) {
				$q->add_legacy( 'tag', self::ids_or_slugs_to_slugs( $raw, 'product_tag' ), self::position( $m, 1 ), null, $raw );
				continue;
			}
			// 4.1.4 (Zendesk 40291): Perfect Brands keys (wpf_filter_pwb_<n>, wpf_filter_pwb_list_<n>) hold pwb-brand term
			// ids; they were looked up in WooCommerce's own product_brand whenever that exists (WooCommerce 9.6+), so
			// they matched nothing, and "_list" was not read at all.
			if ( preg_match( '/^(pr_)?wpf_filter_(pwb|brand|product_brand)(_list)?(?:_(\d+))?$/', $key, $m ) ) {
				$tax = ( 'pwb' === $m[2] && taxonomy_exists( 'pwb-brand' ) ) || ! taxonomy_exists( 'product_brand' ) ? 'pwb-brand' : 'product_brand';
				$q->add_legacy( 'brand', self::ids_or_slugs_to_slugs( $raw, $tax ), self::position( $m, 4 ), null, $raw );
				continue;
			}
			if ( preg_match( '/^(pr_)?wpf_filter_([a-z0-9_-]+?)(?:_(\d+))?$/', $key, $m ) ) {
				$q->add_legacy( sanitize_key( $m[2] ), self::split( $raw ), self::position( $m, 3 ), null, $raw );
				continue;
			}
			if ( 'wpf_min_price' === $key ) {
				$q->price    = is_array( $q->price ) ? $q->price : array( null, null );
				$q->price[0] = self::number( $raw );
				continue;
			}
			if ( 'wpf_max_price' === $key ) {
				$q->price    = is_array( $q->price ) ? $q->price : array( null, null );
				$q->price[1] = self::number( $raw );
				continue;
			}
			if ( 'pr_stock' === $key ) {
				$q->stock = self::stock_value( $raw );
				continue;
			}
			if ( 'pr_onsale' === $key ) {
				$q->sale = '' !== $raw && '0' !== $raw;
				continue;
			}
			if ( 'pr_featured' === $key ) {
				$q->featured = '' !== $raw && '0' !== $raw;
				continue;
			}
			if ( 'pr_rating' === $key ) {
				$q->rating = max( 1, min( 5, (int) $raw ) );
				continue;
			}
			if ( 'pr_author' === $key ) {
				$q->add_terms( 'author', self::split( $raw ) );
				continue;
			}
			if ( 'wpf_orderby' === $key ) {
				$order   = isset( $vars['wpf_order'] ) && is_scalar( $vars['wpf_order'] ) ? strtolower( (string) $vars['wpf_order'] ) : ''; // 4.2.0
				$sort    = sanitize_key( $raw );
				$sort    = ( 'desc' === $order && in_array( $sort . '-desc', self::SORTS, true ) ) ? $sort . '-desc' : $sort;
				$q->sort = in_array( $sort, self::SORTS, true ) ? $sort : null;
				continue;
			}
			if ( in_array( $key, array( 'wpf_order', 'wpf_count', 'wpf_fbv', 'wpf_skip', 'wpf_fid', 'wpf_nocache', 'wpf_pretty', 'wpf_query', 'wpf_tax', 'wpf_group', 'wpf_dpv', 'wpf_ebv', 'wpf_light', 'wpf_id', 'wpf_default', 'wpf_preview', 'wpf_page_type', 'wpf_selftest', 'wpf_place', 'wpf_lic_for' ), true ) ) {
				continue;
			}
			// Form fallback without JavaScript: wpf_<key>_min / wpf_<key>_max number inputs.
			if ( preg_match( '/^wpf_([a-z0-9_-]+)_(min|max)$/', $key, $m ) && is_numeric( str_replace( ',', '.', $raw ) ) ) {
				$rk = sanitize_key( $m[1] );
				$i  = 'min' === $m[2] ? 0 : 1;
				if ( 'price' === $rk ) {
					$q->price       = is_array( $q->price ) ? $q->price : array( null, null );
					$q->price[ $i ] = self::number( $raw );
				} elseif ( '' !== $rk && ! self::taxonomy_for_key( $rk ) ) {
					if ( ! isset( $q->meta[ $rk ] ) ) {
						$q->meta[ $rk ] = array( null, null );
					}
					$q->meta[ $rk ][ $i ] = self::number( $raw );
				}
				continue;
			}
			if ( 'wpf_search' === $key || 'wpf_text' === $key ) {
				$q->q = self::clean_text( $raw ); // 4.1.4: white space collapsed, one cache key per text
				continue;
			}
			// 4.1.0: wpf_<key>_logic=and keeps a 3.x "a,b" (every value) link apart from the block's own setting;
			// wpf_<key>_children=0 keeps a 3.x "_list" (the term itself) link apart from it.
			if ( preg_match( '/^wpf_([a-z0-9_-]+)_logic$/', $key, $m ) && in_array( $raw, array( 'and', 'or' ), true ) ) {
				$q->logic[ sanitize_key( $m[1] ) ] = $raw;
				continue;
			}
			if ( preg_match( '/^wpf_([a-z0-9_-]+)_children$/', $key, $m ) ) {
				$q->children[ sanitize_key( $m[1] ) ] = ( '' !== $raw && '0' !== $raw );
				continue;
			}
			// Canonical names.
			if ( 0 !== strpos( $key, 'wpf_' ) ) {
				continue;
			}
			$name = substr( $key, 4 );
			switch ( $name ) {
				case 'price':
					$q->price = self::range( $raw );
					break;
				case 'stock':
					$q->stock = self::stock_value( $raw );
					break;
				case 'sale':
					$q->sale = '' !== $raw && '0' !== $raw;
					break;
				case 'featured':
					$q->featured = '' !== $raw && '0' !== $raw;
					break;
				case 'rating':
					$q->rating = max( 1, min( 5, (int) $raw ) );
					break;
				case 'sort':
					$sort    = sanitize_key( $raw );
					$q->sort = in_array( $sort, self::SORTS, true ) ? $sort : ( '' !== $sort ? $sort : null );
					break;
				case 'page':
					$q->page = max( 1, (int) $raw );
					break;
				case 'q':
					$q->q = self::clean_text( $raw ); // 4.1.4
					break;
				default:
					$name = sanitize_key( $name );
					if ( '' === $name ) {
						break;
					}
					// A registered block (WooBeWoo_PF_Blocks) owns its key before the text / taxonomy / meta guesses.
					$def = class_exists( 'WooBeWoo_PF_Blocks' ) ? WooBeWoo_PF_Blocks::by_key( $name ) : null;
					if ( $def ) {
						WooBeWoo_PF_Blocks::parse( $def, $raw, $q, $name );
						break;
					}
					if ( self::is_text_key( $name ) ) {
						$q->text[ $name ] = self::clean_text( $raw ); // 4.1.4
						break;
					}
					$tax = self::taxonomy_for_key( $name );
					if ( $tax || 'author' === $name ) {
						$q->add_terms( $name, self::split( $raw ) );
					} elseif ( preg_match( '/^-?[\d.,]*-[\d.,]*$/', $raw ) || is_numeric( $raw ) ) {
						$q->meta[ $name ] = self::range( $raw );
					} elseif ( apply_filters( 'woobewoo_pf_query_accept_key', false, $name, $raw ) ) {
						$q->add_terms( $name, self::split( $raw ) );
					}
					break;
			}
		}
		if ( is_array( $q->price ) && null === $q->price[0] && null === $q->price[1] ) {
			$q->price = null;
		}
		foreach ( $q->meta as $mk => $mr ) {
			if ( null === $mr[0] && null === $mr[1] ) {
				unset( $q->meta[ $mk ] );
			}
		}
		// 4.0.1: a 3.x link with filters and WooCommerce's own `orderby` keeps that order (the engine sorts filtered
		// results). Without filters WooCommerce applies `orderby` itself and the query stays empty.
		if ( ! $q->sort && ! empty( $vars['orderby'] ) && is_string( $vars['orderby'] ) && ! $q->is_empty() ) {
			$legacySort = sanitize_key( $vars['orderby'] );
			if ( 'default' !== $legacySort && in_array( $legacySort, self::SORTS, true ) ) {
				$q->sort = $legacySort;
			}
		}
		return apply_filters( 'woobewoo_pf_query_from_params', $q, $vars );
	}

	/* ------------------------------------------------------------------ building */

	/**
	 * Canonical query vars for a query (instance or normalized array).
	 */
	public static function to_params( $query ) {
		if ( $query instanceof self ) {
			return $query->params();
		}
		if ( is_array( $query ) ) {
			$q = new self();
			foreach ( array( 'terms', 'price', 'stock', 'sale', 'featured', 'rating', 'sort', 'page', 'q', 'meta', 'text', 'extra', 'logic', 'children' ) as $k ) {
				if ( array_key_exists( $k, $query ) ) {
					$q->{$k} = $query[ $k ];
				}
			}
			return $q->params();
		}
		return array();
	}

	/**
	 * Canonical query vars of this query, keys in a stable order (good for cache keys and canonical URLs).
	 */
	public function params() {
		$out  = array();
		$keys = array_keys( $this->terms );
		sort( $keys );
		foreach ( $keys as $k ) {
			$slugs = array_values( array_unique( array_filter( array_map( 'strval', (array) $this->terms[ $k ] ) ) ) );
			if ( $slugs ) {
				sort( $slugs );
				$out[ 'wpf_' . $k ] = implode( ',', $slugs );
			}
		}
		$logicKeys = array_keys( (array) $this->logic );
		sort( $logicKeys );
		foreach ( $logicKeys as $k ) {
			if ( 'and' === $this->logic[ $k ] && ! empty( $this->terms[ $k ] ) && count( $this->terms[ $k ] ) > 1 ) {
				$out[ 'wpf_' . $k . '_logic' ] = 'and';
			}
		}
		$childKeys = array_keys( (array) $this->children );
		sort( $childKeys );
		foreach ( $childKeys as $k ) {
			if ( ! empty( $this->terms[ $k ] ) ) {
				$out[ 'wpf_' . $k . '_children' ] = $this->children[ $k ] ? '1' : '0';
			}
		}
		if ( is_array( $this->price ) && ( null !== $this->price[0] || null !== $this->price[1] ) ) {
			$out['wpf_price'] = self::format_range( $this->price );
		}
		if ( $this->stock ) {
			$out['wpf_stock'] = $this->stock;
		}
		if ( $this->sale ) {
			$out['wpf_sale'] = '1';
		}
		if ( $this->featured ) {
			$out['wpf_featured'] = '1';
		}
		if ( $this->rating ) {
			$out['wpf_rating'] = (string) (int) $this->rating;
		}
		$metaKeys = array_keys( $this->meta );
		sort( $metaKeys );
		foreach ( $metaKeys as $k ) {
			$r = $this->meta[ $k ];
			if ( is_array( $r ) && ( null !== $r[0] || null !== $r[1] ) ) {
				$out[ 'wpf_' . $k ] = self::format_range( $r );
			}
		}
		if ( '' !== $this->q ) {
			$out['wpf_q'] = $this->q;
		}
		$textKeys = array_keys( $this->text );
		sort( $textKeys );
		foreach ( $textKeys as $k ) {
			if ( '' !== (string) $this->text[ $k ] ) {
				$out[ 'wpf_' . $k ] = (string) $this->text[ $k ];
			}
		}
		$extraKeys = array_keys( (array) $this->extra );
		sort( $extraKeys );
		foreach ( $extraKeys as $k ) {
			$k = sanitize_key( $k );
			if ( '' === $k || isset( $out[ 'wpf_' . $k ] ) ) {
				continue;
			}
			$def = class_exists( 'WooBeWoo_PF_Blocks' ) ? WooBeWoo_PF_Blocks::by_key( $k ) : null;
			$v   = class_exists( 'WooBeWoo_PF_Blocks' ) ? WooBeWoo_PF_Blocks::param( $def, $this->extra[ $k ] ) : ( is_array( $this->extra[ $k ] ) ? implode( ',', array_map( 'strval', $this->extra[ $k ] ) ) : (string) $this->extra[ $k ] );
			if ( '' !== $v ) {
				$out[ 'wpf_' . $k ] = $v;
			}
		}
		if ( $this->sort && 'default' !== $this->sort ) {
			$out['wpf_sort'] = $this->sort;
		}
		if ( (int) $this->page > 1 ) {
			$out['wpf_page'] = (string) (int) $this->page;
		}
		return $out;
	}

	/**
	 * Same as params() but without the page (the cache key of counts and the canonical URL ignore paging).
	 */
	public function params_without_page() {
		$p = $this->params();
		unset( $p['wpf_page'] );
		return $p;
	}

	/**
	 * Plain query string URL on a base, then the `woobewoo_pf_filter_url` filter (the platform module turns it into
	 * a pretty path such as /shop/size-42,43/colour-red/price-50-120/).
	 */
	public function to_url( $base = '' ) {
		if ( '' === $base ) {
			$base = self::current_base();
		}
		$params = $this->params();
		$url    = $params ? add_query_arg( array_map( 'rawurlencode', $params ), $base ) : $base;
		$url    = str_replace( '%2C', ',', $url );
		return apply_filters( 'woobewoo_pf_filter_url', $url, $params, $base, $this );
	}

	/**
	 * Current page URL without any filter query vars (the base filter links are built on).
	 *
	 * @version 4.1.3
	 */
	public static function current_base() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( class_exists( 'WooBeWoo_PF_Links' ) ) {
			$links = WooBeWoo_PF_Frame::_()->getModule( 'links' );
			if ( $links && ! empty( $links->active ) && method_exists( $links, 'currentBase' ) ) {
				$archive  = $links->currentBase();
				$basePath = $archive ? (string) wp_parse_url( $archive, PHP_URL_PATH ) : '';
				if ( '' !== $basePath ) {
					$path = $basePath;
				}
			}
		}
		$path = preg_replace( '#/page/\d+/?$#', '/', $path );
		// 4.0.1: the address is printed in markup WordPress may run a second shortcode pass over, so no brackets.
		$path = self::no_brackets( $path );
		$qs   = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$keep = array();
		if ( '' !== $qs ) {
			parse_str( $qs, $all );
			foreach ( (array) $all as $k => $v ) {
				if ( 0 === strpos( $k, 'wpf_' ) || 0 === strpos( $k, 'pr_' ) || 0 === strpos( $k, 'product_tag_' ) || in_array( $k, array( 'paged', 'product-page' ), true ) ) {
					continue;
				}
				// 4.0.1: plain scalar pairs only, URL-encoded, nothing with shortcode brackets.
				if ( ! is_scalar( $v ) || false !== strpbrk( $k . $v, '[]' ) ) {
					continue;
				}
				$keep[ rawurlencode( $k ) ] = rawurlencode( (string) $v );
			}
		}
		// REQUEST_URI already holds the home path of a site in a folder (a subdirectory network site, WordPress in
		// /store/): drop it before home_url() adds it again (/site2/site2/page/ otherwise).
		$homePath = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $homePath && ( $path === $homePath || 0 === strpos( $path, $homePath . '/' ) ) ) {
			$path = (string) substr( $path, strlen( $homePath ) );
		}
		$base = home_url( '' === $path ? '/' : $path );
		return $keep ? add_query_arg( $keep, $base ) : $base;
	}

	public function is_empty() {
		return empty( $this->terms ) && null === $this->price && null === $this->stock && ! $this->sale && ! $this->featured && null === $this->rating && empty( $this->meta ) && '' === $this->q && ! array_filter( $this->text, 'strlen' ) && ! $this->has_extra() && ( ! $this->sort || 'default' === $this->sort );
	}

	/**
	 * Something besides sort and page is picked (used for "filtered" states, bot cache and loop hooks).
	 */
	public function has_filters() {
		return ! empty( $this->terms ) || null !== $this->price || null !== $this->stock || $this->sale || $this->featured || null !== $this->rating || ! empty( $this->meta ) || '' !== $this->q || (bool) array_filter( $this->text, 'strlen' ) || $this->has_extra();
	}

	/**
	 * Is a registered block's value picked (a non-empty entry in $extra)?
	 *
	 * @since 4.0.0
	 */
	public function has_extra() {
		if ( empty( $this->extra ) ) {
			return false;
		}
		if ( class_exists( 'WooBeWoo_PF_Blocks' ) ) {
			return WooBeWoo_PF_Blocks::extra_set( $this->extra );
		}
		foreach ( (array) $this->extra as $v ) {
			if ( is_array( $v ) ? (bool) array_filter( array_map( 'strval', $v ), 'strlen' ) : '' !== (string) $v ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 4.1.4: text a visitor typed (search box, custom field text, the search page term) as the engine searches and
	 * caches it: sanitized, white space collapsed (squash_space()).
	 *
	 * @since 4.1.4
	 */
	public static function clean_text( $raw ) {
		// 4.2.0: brackets are taken out again after the tag clean-up, until nothing changes. Removing a tag or a %XX
		// octet can join the halves of a character reference ("&#9<i>1;") that no_brackets() could not see before it.
		$s = (string) $raw;
		for ( $i = 0; $i < 4; $i++ ) {
			$n = sanitize_text_field( self::no_brackets( $s ) );
			if ( $n === $s ) {
				break;
			}
			$s = $n;
		}
		$s = (string) preg_replace( '/&(?:#0*(?:91|93)|#x0*5[bd]|lsqb|rsqb|lbrack|rbrack);?/i', '', $s );
		return self::squash_space( str_replace( array( '[', ']' ), '', $s ) );
	}

	/**
	 * 4.1.4: a visitor value with no square bracket in any form, for text the filter prints back (search box, chips,
	 * data attributes, the page address) into markup that WordPress may run do_shortcode() over again. Character
	 * references are decoded first, so "&#91;", "&#091;", "&#x5B;" or "&lsqb;" cannot come back as "[" in wp_kses()
	 * or in core's unescape_invalid_shortcodes() (Patchstack, Dec 2026: before, only the literal "[" and "]" were
	 * removed). Up to five rounds ("&amp;#91;" too); a bracket reference still left after them is removed as well.
	 *
	 * @since 4.1.4
	 */
	public static function no_brackets( $raw ) {
		$s = (string) $raw;
		// 4.2.0: repeated until nothing changes. Taking a bracket out can join the two halves of a reference
		// ("&#9[1;" becomes "&#91;"), which one pass left in the text. A value still changing after eight passes is
		// built to do that: it loses every "&", and no reference can be written without one.
		for ( $pass = 0; $pass < 8; $pass++ ) {
			$before = $s;
			for ( $i = 0; $i < 5 && false !== strpos( $s, '&' ); $i++ ) {
				$d = html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( $d === $s ) {
					break;
				}
				$s = $d;
			}
			$s = (string) preg_replace( '/&(?:#0*(?:91|93)|#x0*5[bd]|lsqb|rsqb|lbrack|rbrack);?/i', '', $s );
			$s = str_replace( array( '[', ']' ), '', $s );
			if ( $s === $before ) {
				return $s;
			}
		}
		return str_replace( array( '&', '[', ']' ), '', $s );
	}

	/**
	 * 4.1.4: every run of white space (non-breaking and other Unicode spaces too) as one space, trimmed. Nothing else
	 * changes, so the text searched and the text a cache key is made of stay the same.
	 *
	 * @since 4.1.4
	 */
	public static function squash_space( $text ) {
		$text = (string) $text;
		$out  = preg_replace( '/[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]+/u', ' ', $text );
		return trim( null === $out ? $text : $out );
	}

	/**
	 * Keys of the extra text search blocks: cf_<key> (custom field text) and q2, q3 … (more search boxes).
	 */
	public static function is_text_key( $key ) {
		return (bool) preg_match( '/^(q\d+|cf_[a-z0-9_-]+)$/', (string) $key );
	}

	/**
	 * Custom field keys a Search by text block searches (Pro "Search in: Custom fields"), as typed.
	 */
	public static function search_meta_keys( $settings ) {
		$s  = is_array( $settings ) ? $settings : array();
		$on = isset( $s['f_search_by_meta_fields'] ) && ! in_array( strtolower( trim( (string) $s['f_search_by_meta_fields'] ) ), array( '', '0', 'no', 'false', 'off' ), true );
		if ( ! $on || empty( $s['f_search_by_meta_fields_list'] ) ) {
			return array();
		}
		$keys = array();
		foreach ( explode( ',', (string) $s['f_search_by_meta_fields_list'] ) as $k ) {
			$k = trim( wp_strip_all_tags( $k ) );
			if ( '' !== $k && preg_match( '/^[A-Za-z0-9_\-]{1,191}$/', $k ) ) {
				$keys[] = $k;
			}
		}
		return array_values( array_unique( $keys ) );
	}

	public function add_terms( $key, $slugs ) {
		$slugs = array_values( array_filter( array_map( 'sanitize_title', (array) $slugs ) ) );
		if ( ! $slugs ) {
			return;
		}
		$key = sanitize_key( $key );
		if ( ! isset( $this->terms[ $key ] ) ) {
			$this->terms[ $key ] = array();
		}
		$this->terms[ $key ] = array_values( array_unique( array_merge( $this->terms[ $key ], $slugs ) ) );
	}

	public function hash( $extra = array() ) {
		return md5( wp_json_encode( array( $this->params(), $extra ) ) );
	}

	/**
	 * A selection from a 3.x link name. The merged set keeps a filter with one block per taxonomy as before; the
	 * position (the block's index in the filter's block list, Classic setUniqueBlockId()) lets the engine hand it
	 * to the right block when the filter has several blocks on one taxonomy (resolve_blocks()). In a 3.x link ","
	 * between values means every value (AND) inside the block, "|" means any (OR); the engine honors that.
	 *
	 * @since 4.1.0
	 */
	public function add_legacy( $facet, $slugs, $n, $children, $raw ) {
		$facet = sanitize_key( $facet );
		$slugs = array_values( array_filter( array_map( 'sanitize_title', (array) $slugs ) ) );
		if ( '' === $facet || ! $slugs ) {
			return;
		}
		$raw   = (string) $raw;
		$logic = ( count( $slugs ) > 1 && false !== strpos( $raw, ',' ) && false === strpos( $raw, '|' ) ) ? 'and' : 'or';
		if ( ! isset( $this->legacy[ $facet ] ) ) {
			$this->legacy[ $facet ] = array();
		}
		$this->legacy[ $facet ][] = array(
			'n'        => $n,
			'slugs'    => $slugs,
			'children' => $children,
			'logic'    => $logic,
		);
		$this->add_terms( $facet, $slugs );
		if ( 'and' === $logic ) {
			$this->logic[ $facet ] = 'and';
		}
		if ( null !== $children ) {
			$this->children[ $facet ] = (bool) $children;
		}
	}

	/**
	 * Hand the 3.x selections to the blocks of a filter with several blocks on one taxonomy: the entry whose
	 * position matches a block's index goes to that block's key (category, category-2, ...), the rest to the first
	 * block. The engine calls this once its blocks are known; with one block per taxonomy nothing changes.
	 *
	 * @since 4.1.0
	 */
	public function resolve_blocks( $blocks ) {
		if ( ! $this->legacy ) {
			return;
		}
		$byFacet = array();
		foreach ( (array) $blocks as $b ) {
			if ( isset( $b['kind'], $b['key'] ) && 'terms' === $b['kind'] ) {
				$facet               = isset( $b['facet'] ) ? $b['facet'] : $b['key'];
				$byFacet[ $facet ][] = array(
					'key'   => $b['key'],
					'index' => isset( $b['index'] ) && null !== $b['index'] ? (int) $b['index'] : -1,
				);
			}
		}
		foreach ( $this->legacy as $facet => $entries ) {
			if ( empty( $byFacet[ $facet ] ) || count( $byFacet[ $facet ] ) < 2 ) {
				continue;
			}
			$all = array();
			foreach ( $entries as $e ) {
				$all = array_merge( $all, $e['slugs'] );
			}
			if ( isset( $this->terms[ $facet ] ) ) {
				$this->terms[ $facet ] = array_values( array_diff( $this->terms[ $facet ], $all ) );
				if ( ! $this->terms[ $facet ] ) {
					unset( $this->terms[ $facet ] );
				}
			}
			unset( $this->logic[ $facet ], $this->children[ $facet ] );
			$first = $byFacet[ $facet ][0]['key'];
			foreach ( $entries as $e ) {
				$key = $first;
				if ( null !== $e['n'] ) {
					foreach ( $byFacet[ $facet ] as $cand ) {
						if ( $cand['index'] === (int) $e['n'] ) {
							$key = $cand['key'];
							break;
						}
					}
				}
				$this->add_terms( $key, $e['slugs'] );
				if ( 'and' === $e['logic'] ) {
					$this->logic[ $key ] = 'and';
				}
				if ( null !== $e['children'] ) {
					$this->children[ $key ] = (bool) $e['children'];
				}
			}
		}
		$this->legacy = array();
	}

	/**
	 * The block position captured by a 3.x link name (null when the name has none).
	 */
	private static function position( $m, $i ) {
		return ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) ? (int) $m[ $i ] : null;
	}

	/* ------------------------------------------------------------------ keys and taxonomies */

	/**
	 * Taxonomy for a block key: category|tag|brand, an attribute slug (pa_<key>) or a custom taxonomy name.
	 */
	public static function taxonomy_for_key( $key ) {
		$key = sanitize_key( $key );
		if ( isset( self::FIXED[ $key ] ) ) {
			if ( 'brand' === $key ) {
				return taxonomy_exists( 'product_brand' ) ? 'product_brand' : ( taxonomy_exists( 'pwb-brand' ) ? 'pwb-brand' : 'product_brand' );
			}
			return self::FIXED[ $key ];
		}
		if ( in_array( $key, self::RESERVED, true ) || 'author' === $key ) {
			return '';
		}
		$custom = apply_filters( 'woobewoo_pf_taxonomy_for_key', '', $key );
		if ( $custom ) {
			return $custom;
		}
		if ( taxonomy_exists( 'pa_' . $key ) ) {
			return 'pa_' . $key;
		}
		if ( taxonomy_exists( $key ) && in_array( 'product', (array) get_taxonomy( $key )->object_type, true ) ) {
			$t = get_taxonomy( $key );
			// 4.0.2: internal taxonomies (not public and without an admin screen) are not filter keys.
			if ( empty( $t->public ) && empty( $t->publicly_queryable ) && empty( $t->show_ui ) ) {
				return '';
			}
			return $key;
		}
		// 4.1.0: a second block on the same taxonomy has the key of the first plus "-2", "-3" ...
		if ( preg_match( '/^(.+)-\d+$/', $key, $m ) ) {
			return self::taxonomy_for_key( $m[1] );
		}
		return '';
	}

	/**
	 * Block key for a taxonomy (inverse of taxonomy_for_key).
	 */
	public static function key_for_taxonomy( $taxonomy ) {
		switch ( $taxonomy ) {
			case 'product_cat':
				return 'category';
			case 'product_tag':
				return 'tag';
			case 'product_brand':
			case 'pwb-brand':
				return 'brand';
		}
		if ( 0 === strpos( $taxonomy, 'pa_' ) ) {
			$key = sanitize_key( substr( $taxonomy, 3 ) );
			return in_array( $key, self::RESERVED, true ) ? 'attr-' . $key : $key;
		}
		return sanitize_key( $taxonomy );
	}

	/**
	 * Block key for a filter block (the builder's block array).
	 */
	public static function block_key( $block ) {
		$id = isset( $block['id'] ) ? $block['id'] : '';
		$s  = isset( $block['settings'] ) && is_array( $block['settings'] ) ? $block['settings'] : array();
		switch ( $id ) {
			case 'wpfCategory':
				return 'category';
			case 'wpfTags':
				return 'tag';
			case 'wpfBrand':
			case 'wpfPerfectBrand':
				return 'brand';
			case 'wpfAuthor':
			case 'wpfVendors':
				return 'author';
			case 'wpfPrice':
			case 'wpfPriceRange':
				return 'price';
			case 'wpfInStock':
				return 'stock';
			case 'wpfOnSale':
				return 'sale';
			case 'wpfFeatured':
				return 'featured';
			case 'wpfRating':
				return 'rating';
			case 'wpfSortBy':
				return 'sort';
			case 'wpfSearchText':
				// A "Custom field text" block searches its own fields under its own key (wpf_cf_<key>).
				$metaKeys = self::search_meta_keys( $s );
				return $metaKeys ? 'cf_' . substr( sanitize_key( implode( '-', $metaKeys ) ), 0, 60 ) : 'q';
			case 'wpfSearchNumber':
			case 'wpfCustomField':
				// Pro's builder writes the picked field to f_custom_meta_field; the Pro save hook copies it to f_meta_key
				// on Save only, so read both (the unsaved builder preview has only the first).
				// The Free builder's "Which custom field" writes f_customfield_ (3.x key).
				$key = empty( $s['f_custom_fields'] ) ? ( empty( $s['f_meta_key'] ) ? ( empty( $s['f_custom_meta_field'] ) ? ( empty( $s['f_customfield_'] ) ? '' : $s['f_customfield_'] ) : $s['f_custom_meta_field'] ) : $s['f_meta_key'] ) : $s['f_custom_fields'];
				return sanitize_key( $key );
			case 'wpfAttribute':
				$tax = self::block_taxonomy( $block );
				return $tax ? self::key_for_taxonomy( $tax ) : '';
		}
		// A registered block (WooBeWoo_PF_Blocks) names its own key.
		$def = class_exists( 'WooBeWoo_PF_Blocks' ) ? WooBeWoo_PF_Blocks::get( $id ) : null;
		if ( $def ) {
			return WooBeWoo_PF_Blocks::key_of( $def, $block );
		}
		return apply_filters( 'woobewoo_pf_block_key', '', $block );
	}

	/**
	 * The engine key of every block of a filter, by uniqId, with the suffix a second block on the same facet gets
	 * (category, category-2), in the order the filter lists them: the same rule as WooBeWoo_PF_Frontend4::blocks().
	 * A block that is off, or that the engine cannot run, gets ''.
	 *
	 * @since 4.1.0
	 */
	public static function block_keys( $order ) {
		$out  = array();
		$seen = array();
		foreach ( (array) $order as $i => $block ) {
			$uniq         = ( is_array( $block ) && ! empty( $block['uniqId'] ) ) ? (string) $block['uniqId'] : (string) $i;
			$out[ $uniq ] = '';
			if ( ! is_array( $block ) || empty( $block['id'] ) || ! class_exists( 'WooBeWoo_PF_Engine' ) || ! class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
				continue;
			}
			if ( ! WooBeWoo_PF_Frontend4::block_setting( $block, 'f_enable' ) ) {
				continue;
			}
			$nb = WooBeWoo_PF_Engine::unique_block( WooBeWoo_PF_Engine::normalize_block( $block, $i ), $seen );
			if ( ! $nb ) {
				continue;
			}
			$seen[ $nb['key'] ] = 1;
			$out[ $uniq ]       = $nb['key'];
		}
		return $out;
	}

	/**
	 * Taxonomy of a block, when it has one.
	 */
	public static function block_taxonomy( $block ) {
		$id = isset( $block['id'] ) ? $block['id'] : '';
		$s  = isset( $block['settings'] ) && is_array( $block['settings'] ) ? $block['settings'] : array();
		switch ( $id ) {
			case 'wpfCategory':
				return 'product_cat';
			case 'wpfTags':
				return 'product_tag';
			case 'wpfBrand':
				return 'product_brand';
			case 'wpfPerfectBrand':
				return 'pwb-brand';
			case 'wpfAttribute':
				if ( ! empty( $s['f_taxonomy'] ) && taxonomy_exists( $s['f_taxonomy'] ) ) {
					return $s['f_taxonomy'];
				}
				$attrId = empty( $s['f_list'] ) ? 0 : (int) $s['f_list'];
				if ( $attrId && function_exists( 'wc_attribute_taxonomy_name_by_id' ) ) {
					$name = wc_attribute_taxonomy_name_by_id( $attrId );
					return $name ? $name : '';
				}
				return '';
		}
		return (string) apply_filters( 'woobewoo_pf_block_taxonomy', '', $block );
	}

	/**
	 * Query vars to register with WordPress (so the platform's parse_request values survive).
	 */
	public static function query_vars() {
		$vars = array( 'wpf_price', 'wpf_stock', 'wpf_sale', 'wpf_featured', 'wpf_rating', 'wpf_sort', 'wpf_page', 'wpf_q', 'wpf_category', 'wpf_tag', 'wpf_brand', 'wpf_author' );
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( (array) wc_get_attribute_taxonomies() as $a ) {
				$vars[] = 'wpf_' . sanitize_key( $a->attribute_name );
			}
		}
		if ( class_exists( 'WooBeWoo_PF_Blocks' ) ) {
			$vars = array_merge( $vars, WooBeWoo_PF_Blocks::query_keys() );
		}
		return array_unique( $vars );
	}

	/* ------------------------------------------------------------------ helpers */

	public static function split( $raw ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/[,|]/', (string) $raw ) ) ) );
	}

	/**
	 * "50-120" => array( 50.0, 120.0 ); "50-" => array( 50.0, null ); "-120" => array( null, 120.0 ); "50" => array( 50.0, 50.0 ).
	 */
	public static function range( $raw ) {
		$raw = str_replace( ' ', '', (string) $raw );
		if ( preg_match( '/^(-?[\d.,]*)-([\d.,]*)$/', $raw, $m ) && ( '' !== $m[1] || '' !== $m[2] ) ) {
			return array( self::number( $m[1] ), self::number( $m[2] ) );
		}
		if ( is_numeric( str_replace( ',', '.', $raw ) ) ) {
			$n = self::number( $raw );
			return array( $n, $n );
		}
		return array( null, null );
	}

	public static function format_range( $r ) {
		$min = null === $r[0] ? '' : self::trim_number( $r[0] );
		$max = null === $r[1] ? '' : self::trim_number( $r[1] );
		return $min . '-' . $max;
	}

	public static function number( $v ) {
		$v = str_replace( ',', '.', trim( (string) $v ) );
		if ( '' === $v || ! is_numeric( $v ) ) {
			return null;
		}
		return (float) $v;
	}

	public static function trim_number( $n ) {
		$s = rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
		return '' === $s || '-' === $s ? '0' : $s;
	}

	public static function stock_value( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		$raw = explode( ',', $raw )[0];
		switch ( $raw ) {
			case 'in':
			case 'instock':
				return 'in';
			case 'out':
			case 'outofstock':
				return 'out';
			case 'backorder':
			case 'on':
			case 'onbackorder':
				return 'backorder';
		}
		return null;
	}

	/**
	 * Legacy values may be term ids: turn them into slugs.
	 */
	private static function ids_or_slugs_to_slugs( $raw, $taxonomy ) {
		$out = array();
		foreach ( self::split( $raw ) as $v ) {
			if ( ctype_digit( (string) $v ) ) {
				$term = get_term( (int) $v, $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					$out[] = $term->slug;
				}
			} else {
				$out[] = sanitize_title( $v );
			}
		}
		return $out;
	}
}
