<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Aws Class
 *
 * Advanced Woo Search (https://wordpress.org/plugins/advanced-woo-search/) on its search results page with the 4.0
 * engine, as the Classic engine does through `aws_search_results_products_ids`:
 *  - Advanced Woo Search's matches for the term are the search page's products: woobewoo_pf_search_page_ids answers
 *    with them (aws_search( $term, 'ids' )), so the filter narrows and counts those instead of running its own LIKE
 *    on the term, on the page and in the JSON endpoint;
 *  - Advanced Woo Search renders its search page itself (it replaces the main query's SQL with its own results, so
 *    the post__in the engine puts on the main query has no effect). With something picked or sorted in the filter,
 *    its list of ids becomes the engine's answer, in the engine's order: a filtered search page that is loaded,
 *    reloaded, opened from a shared link or reached with Back shows the same products as the live update;
 *  - with the default sort, results keep Advanced Woo Search's relevance order (woobewoo_pf_engine_order_sql, FIELD()).
 *
 * Active only while Advanced Woo Search is (function aws_search) and only on its own search page: its form sends
 * type_aws, without which it leaves the search to WordPress (in the JSON endpoint the page address, ctx base, tells).
 *
 * @version 4.1.4
 * @since   4.1.4
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Aws {

	/**
	 * Booted once.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * True while this class asks Advanced Woo Search for a term's ids (its result filters pass them through).
	 *
	 * @var bool
	 */
	private static $asking = false;

	/**
	 * The engine's ids that replaced Advanced Woo Search's list on this page (its order is kept), or null.
	 *
	 * @var array|null
	 */
	private static $driving = null;

	/**
	 * Advanced Woo Search's ids of this request by term.
	 *
	 * @var array
	 */
	private static $found = array();

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		// Advanced Woo Search may load after this plugin: the hooks are always added and check active() when they run.
		add_filter( 'woobewoo_pf_search_page_ids', array( __CLASS__, 'searchPageIds' ), 10, 3 );
		// After the Classic engine's own callback (10), which narrows by a classic filter's picks.
		add_filter( 'aws_search_results_products_ids', array( __CLASS__, 'resultIds' ), 20, 3 );
		add_filter( 'aws_products_order_by', array( __CLASS__, 'orderBy' ), 99, 2 );
		add_filter( 'aws_search_page_products_order', array( __CLASS__, 'keepOrder' ), 99, 2 );
		// After Merchandising (10), the Pro search engines (20) and FiboSearch (30).
		add_filter( 'woobewoo_pf_engine_order_sql', array( __CLASS__, 'orderSql' ), 31, 3 );
	}

	/**
	 * Is Advanced Woo Search running?
	 */
	public static function active() {
		return function_exists( 'aws_search' );
	}

	/**
	 * True while this class asks Advanced Woo Search for ids (the Classic engine's callback leaves them alone).
	 */
	public static function asking() {
		return self::$asking;
	}

	/**
	 * Is this Advanced Woo Search's search results page? On a page: type_aws in the request, as Advanced Woo Search
	 * checks it (AWS_Helpers::aws_searchpage_enabled()). In the JSON endpoint: type_aws in the page address (ctx base).
	 *
	 * @param array $ctx Page context.
	 * @return bool
	 */
	public static function onSearchPage( $ctx = array() ) {
		if ( ! wp_doing_ajax() ) {
			return isset( $_GET['type_aws'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence only, as Advanced Woo Search reads it
		}
		$query = isset( $ctx['base'] ) ? (string) wp_parse_url( (string) $ctx['base'], PHP_URL_QUERY ) : '';
		if ( '' === $query ) {
			return false;
		}
		wp_parse_str( $query, $args );
		return isset( $args['type_aws'] );
	}

	/**
	 * woobewoo_pf_search_page_ids: Advanced Woo Search's ids for the term, or null (the engine's own search).
	 *
	 * @param array|null $ids  An earlier answer (kept when set).
	 * @param string     $term The search page term.
	 * @param array      $ctx  Page context.
	 * @return array|null
	 */
	public static function searchPageIds( $ids, $term, $ctx = array() ) {
		if ( null !== $ids || '' === (string) $term || ! self::active() || ! self::onSearchPage( $ctx ) ) {
			return $ids;
		}
		$key = WooBeWoo_PF_Engine::text_key( $term );
		if ( ! isset( self::$found[ $key ] ) ) {
			self::$asking = true;
			try {
				$found = aws_search( (string) $term, 'ids' );
			} catch ( Throwable $e ) {
				$found = null;
			}
			self::$asking = false;
			if ( ! is_array( $found ) ) {
				return null;
			}
			self::$found[ $key ] = self::roots( $found );
		}
		return self::$found[ $key ];
	}

	/**
	 * aws_search_results_products_ids (Advanced Woo Search's search page): with something picked or sorted in a 4.0
	 * filter, the engine's ids (Advanced Woo Search's matches, narrowed and in the filter's order) replace its list.
	 *
	 * @param array  $ids  Advanced Woo Search's ids.
	 * @param string $term Its search term.
	 * @param array  $data Its search data.
	 * @return array
	 */
	public static function resultIds( $ids, $term = '', $data = array() ) {
		if ( self::$asking || wp_doing_ajax() || is_admin() || ! self::onSearchPage() || ! class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
			return $ids;
		}
		$cur = WooBeWoo_PF_Frontend4::$current;
		if ( empty( $cur['engine'] ) || empty( $cur['query'] ) || $cur['query']->is_empty() ) {
			return $ids; // Nothing picked or sorted: Advanced Woo Search's own list and order.
		}
		$engine = $cur['engine'];
		// The engine keeps a search plugin's term in search_term (its own search, search, is then off).
		$own = ! empty( $engine->ctx['search_term'] ) ? (string) $engine->ctx['search_term'] : '';
		if ( '' === $own || WooBeWoo_PF_Engine::text_key( $own ) !== WooBeWoo_PF_Engine::text_key( (string) $term ) ) {
			return $ids; // Another search (a widget's or a second query): not this page's.
		}
		self::$driving = array_values( array_map( 'intval', (array) $engine->all_ids( $cur['query']->sort ) ) );
		return self::$driving;
	}

	/**
	 * woobewoo_pf_engine_order_sql (default sort): Advanced Woo Search's relevance order for an engine whose base set
	 * is its answer for the term.
	 *
	 * @param string             $custom ORDER BY from an earlier callback, or ''.
	 * @param string             $sort   Sort key.
	 * @param WooBeWoo_PF_Engine $engine Engine.
	 * @return string
	 */
	public static function orderSql( $custom, $sort, $engine = null ) {
		if ( ( $sort && 'default' !== $sort && 'menu_order' !== $sort ) || ! is_object( $engine ) || empty( $engine->ctx['search_term'] ) || empty( $engine->ctx['include'] ) ) {
			return $custom;
		}
		$key = WooBeWoo_PF_Engine::text_key( (string) $engine->ctx['search_term'] );
		$ids = array_values( array_filter( array_map( 'absint', (array) $engine->ctx['include'] ) ) );
		if ( ! isset( self::$found[ $key ] ) || self::$found[ $key ] !== $ids || false !== strpos( (string) $custom, 'FIELD(p.product_id' ) ) {
			return $custom; // Not Advanced Woo Search's answer, or another search plugin's order is already there.
		}
		if ( count( $ids ) < 2 || count( $ids ) > (int) apply_filters( 'woobewoo_pf_aws_order_limit', 5000 ) ) {
			return $custom;
		}
		$field   = 'FIELD(p.product_id, ' . implode( ',', $ids ) . ')';
		$default = 'p.menu_order ASC, p.title ASC, p.product_id ASC';
		if ( '' === (string) $custom ) {
			return $field . ', ' . $default;
		}
		if ( false !== strpos( $custom, $default ) ) {
			return str_replace( $default, $field . ', ' . $default, $custom );
		}
		return $custom . ', ' . $field;
	}

	/**
	 * aws_products_order_by: no sorting of its own over the engine's ordered list.
	 *
	 * @param string $orderBy Order by value.
	 * @param object $query   Page query.
	 * @return string
	 */
	public static function orderBy( $orderBy, $query = null ) {
		return null !== self::$driving ? 'wpf4' : $orderBy;
	}

	/**
	 * aws_search_page_products_order: the engine's order for the engine's list.
	 *
	 * @param array  $products Products ids after Advanced Woo Search's ordering.
	 * @param string $orderBy  Order by value.
	 * @return array
	 */
	public static function keepOrder( $products, $orderBy = '' ) {
		if ( null === self::$driving || ! is_array( $products ) ) {
			return $products;
		}
		$pos = array_flip( self::$driving );
		usort(
			$products,
			function ( $a, $b ) use ( $pos ) {
				$a = is_array( $a ) && isset( $a['id'] ) ? (int) $a['id'] : (int) $a;
				$b = is_array( $b ) && isset( $b['id'] ) ? (int) $b['id'] : (int) $b;
				$pa = isset( $pos[ $a ] ) ? $pos[ $a ] : PHP_INT_MAX;
				$pb = isset( $pos[ $b ] ) ? $pos[ $b ] : PHP_INT_MAX;
				return $pa <=> $pb;
			}
		);
		return $products;
	}

	/**
	 * Product ids in their order: a variation counts as its parent product (the engine's base set is of products).
	 */
	private static function roots( $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$ph   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'product_variation' AND post_parent > 0 AND ID IN ($ph)", $ids ), OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- core table name; the %d placeholders are in $ph
		$out  = array();
		foreach ( $ids as $id ) {
			$root         = isset( $rows[ $id ] ) ? (int) $rows[ $id ]->post_parent : $id;
			$out[ $root ] = $root;
		}
		return array_values( $out );
	}
}
