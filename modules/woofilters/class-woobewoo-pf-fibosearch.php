<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Fibosearch Class
 *
 * FiboSearch (AJAX Search for WooCommerce, https://wordpress.org/plugins/ajax-search-for-woocommerce/) on the search
 * results page with the 4.0 engine, as the Classic engine already does: FiboSearch's matches are the products of the
 * search page, and the filter narrows and counts those (woobewoo_pf_search_page_ids) instead of running its own LIKE
 * on the term.
 *
 * FiboSearch finds its ids in its own pre_get_posts on the search page (after WooCommerce's product query, where the
 * engine feeds the main query) and nowhere else: the JSON endpoint has no main query. So:
 *  - a late pre_get_posts (after FiboSearch's) reads the ids (`dgwt/wcas/search_page/result_post_ids`, else the
 *    post__in FiboSearch put on a main query the engine left alone), keeps them per term for an hour in the engine
 *    cache (it counts into the engine's row cap) and runs the engine's main query hook again with them;
 *  - woobewoo_pf_search_page_ids answers from those ids on the page and in the JSON endpoint; when the JSON endpoint
 *    has none kept (the page came from a page cache, or the hour went by), it asks FiboSearch Free for them
 *    (DgoraWcas\Helpers::searchProducts(), as FiboSearch's own filter integrations do); without an answer the
 *    engine's own search of the term runs as before;
 *  - with the default sort, results keep FiboSearch's relevance order (woobewoo_pf_engine_order_sql, FIELD()).
 *
 * Active only while FiboSearch is (class DGWT_WC_Ajax_Search or function dgwt_wcas), and only on FiboSearch's own
 * search page: its form sends dgwt_wcas, without which FiboSearch leaves the search to WordPress (in the JSON
 * endpoint the page address, ctx base, tells). A theme's plain search form keeps the engine's own search.
 *
 * @version 4.1.4
 * @since   4.1.4
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Fibosearch {

	/**
	 * pre_get_posts priority of the late hook: after FiboSearch's own search page hook (900001 in current versions).
	 */
	const LATE = 999999;

	/**
	 * Seconds the ids of a term are kept for the JSON endpoint.
	 */
	const TTL = HOUR_IN_SECONDS;

	/**
	 * Booted once.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Ids of this request by cache key.
	 *
	 * @var array
	 */
	private static $found = array();

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		// FiboSearch may load after this plugin: the hooks are always added and check active() when they run.
		add_filter( 'woobewoo_pf_search_page_ids', array( __CLASS__, 'searchPageIds' ), 10, 3 );
		add_action( 'pre_get_posts', array( __CLASS__, 'afterFiboSearch' ), self::LATE );
		// After Merchandising (10) and the Pro search engines (20).
		add_filter( 'woobewoo_pf_engine_order_sql', array( __CLASS__, 'orderSql' ), 30, 3 );
	}

	/**
	 * Is FiboSearch (Free or Pro) running?
	 */
	public static function active() {
		return class_exists( 'DGWT_WC_Ajax_Search' ) || function_exists( 'dgwt_wcas' );
	}

	/**
	 * Cache key of a term's ids: normalized term (WooBeWoo_PF_Engine::text_key()) and language.
	 */
	public static function key( $term ) {
		return 'wpf4_' . md5( wp_json_encode( array( 'fibosearch', WooBeWoo_PF_Engine::text_key( $term ), WooBeWoo_PF_Engine::lang() ) ) );
	}

	/**
	 * woobewoo_pf_search_page_ids: FiboSearch's ids for the term, or null (the engine's own search).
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
		$key = self::key( $term );
		if ( isset( self::$found[ $key ] ) ) {
			return self::$found[ $key ];
		}
		// The search page after FiboSearch searched (its ids belong to the main query's term only).
		if ( ! wp_doing_ajax() && isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof WP_Query && $key === self::key( WooBeWoo_PF_Frontend4::search_term( $GLOBALS['wp_query'] ) ) ) {
			$live = self::fromFiboSearch();
			if ( $live ) {
				self::remember( $key, $live );
				return self::$found[ $key ];
			}
		}
		// The JSON endpoint, or the page before FiboSearch searched: the ids kept from the page.
		$kept = self::kept( $key );
		if ( $kept ) {
			self::$found[ $key ] = $kept;
			return $kept;
		}
		// The JSON endpoint with nothing kept: FiboSearch's answer for the term, asked directly.
		if ( wp_doing_ajax() ) {
			$asked = self::ask( $term );
			if ( null !== $asked ) {
				self::remember( $key, $asked );
				return $asked;
			}
		}
		return null;
	}

	/**
	 * Is this FiboSearch's search results page? On a page: dgwt_wcas in the request, as FiboSearch checks it
	 * (DgoraWcas\Helpers::isSearchQuery()). In the JSON endpoint: dgwt_wcas in the page address (ctx base).
	 *
	 * @param array $ctx Page context.
	 * @return bool
	 */
	public static function onSearchPage( $ctx = array() ) {
		if ( ! wp_doing_ajax() ) {
			return isset( $_GET['dgwt_wcas'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence only, as FiboSearch reads it
		}
		$query = isset( $ctx['base'] ) ? (string) wp_parse_url( (string) $ctx['base'], PHP_URL_QUERY ) : '';
		if ( '' === $query ) {
			return false;
		}
		wp_parse_str( $query, $args );
		return isset( $args['dgwt_wcas'] );
	}

	/**
	 * FiboSearch Free's product ids for a term (DgoraWcas\Helpers::searchProducts()), as products; null when it cannot
	 * be asked: FiboSearch Pro (its search page reads its own index), an older FiboSearch, or inside pre_get_posts
	 * (FiboSearch refuses that).
	 *
	 * @param string $term The search page term.
	 * @return array|null
	 */
	private static function ask( $term ) {
		if ( doing_action( 'pre_get_posts' ) || ! class_exists( '\DgoraWcas\Helpers' ) || ! method_exists( '\DgoraWcas\Helpers', 'searchProducts' ) ) {
			return null;
		}
		if ( function_exists( 'dgoraAsfwFs' ) && is_object( dgoraAsfwFs() ) && method_exists( dgoraAsfwFs(), 'is_premium' ) && dgoraAsfwFs()->is_premium() ) {
			return null;
		}
		try {
			$ids = \DgoraWcas\Helpers::searchProducts( (string) $term );
		} catch ( Throwable $e ) {
			return null;
		}
		return is_array( $ids ) ? self::roots( $ids ) : null;
	}

	/**
	 * pre_get_posts, after FiboSearch: keep its ids for the term and feed the main query again with them.
	 *
	 * @param WP_Query $q Query.
	 */
	public static function afterFiboSearch( $q ) {
		if ( is_admin() || ! $q instanceof WP_Query || ! $q->is_main_query() || ! $q->is_search() || ! self::active() || ! self::onSearchPage() || ! class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
			return;
		}
		$term = WooBeWoo_PF_Frontend4::search_term( $q );
		if ( '' === $term || ! WooBeWoo_PF_Frontend4::active_filter( $q ) ) {
			return;
		}
		$ids = self::fromFiboSearch();
		if ( ! $ids && 'post__in' === $q->get( 'orderby' ) ) {
			// FiboSearch narrowed the main query itself (relevance order) while the engine left it alone.
			$ids = self::roots( WooBeWoo_PF_Frontend4::post_in_added_later( $q ) );
		}
		if ( ! $ids ) {
			return; // No answer (a blocked phrase, FiboSearch's search page switched off): the engine's own search stays.
		}
		self::remember( self::key( $term ), $ids );
		WooBeWoo_PF_Frontend4::reapply_main_query( $q );
	}

	/**
	 * woobewoo_pf_engine_order_sql (default sort): FiboSearch's relevance order for an engine whose base set is its ids.
	 *
	 * @param string             $custom ORDER BY from an earlier callback, or ''.
	 * @param string             $sort   Sort key.
	 * @param WooBeWoo_PF_Engine $engine Engine.
	 * @return string
	 */
	public static function orderSql( $custom, $sort, $engine = null ) {
		if ( ( $sort && 'default' !== $sort && 'menu_order' !== $sort ) || ! is_object( $engine ) || empty( $engine->ctx['search_term'] ) || empty( $engine->ctx['include'] ) || ! self::active() ) {
			return $custom;
		}
		$ids = array_values( array_filter( array_map( 'absint', (array) $engine->ctx['include'] ) ) );
		if ( count( $ids ) < 2 || count( $ids ) > (int) apply_filters( 'woobewoo_pf_fibosearch_order_limit', 5000 ) ) {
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
	 * FiboSearch's ids for the search page's main query (empty before it searched), as products.
	 */
	private static function fromFiboSearch() {
		$ids = apply_filters( 'dgwt/wcas/search_page/result_post_ids', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- FiboSearch's own hook, read as the Classic engine reads it
		return is_array( $ids ) ? self::roots( $ids ) : array();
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

	/**
	 * The ids kept for a key (object cache, then transient), or an empty array.
	 */
	private static function kept( $key ) {
		$kept = wp_cache_get( $key, WooBeWoo_PF_Engine::CACHE_GROUP );
		if ( false === $kept ) {
			$kept = get_transient( $key );
		}
		return is_array( $kept ) ? array_values( array_filter( array_map( 'absint', $kept ) ) ) : array();
	}

	/**
	 * Use the ids for the rest of this request and keep them an hour for the JSON endpoint (written only when changed).
	 */
	private static function remember( $key, $ids ) {
		self::$found[ $key ] = $ids;
		if ( self::kept( $key ) !== $ids ) {
			WooBeWoo_PF_Engine::cache_set( $key, $ids, max( 60, (int) apply_filters( 'woobewoo_pf_fibosearch_ttl', self::TTL ) ) );
		}
	}
}
