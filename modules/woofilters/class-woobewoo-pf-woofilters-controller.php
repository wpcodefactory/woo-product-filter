<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Woofilters_Controller Class
 *
 * @version 4.0.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Woofilters_Controller extends WooBeWoo_PF_Controller {

	protected $_code = 'woofilters';

	/**
	 * Largest page size the saved filter allows (count_product_shop, per-page dropdown), set per AJAX request.
	 *
	 * @since 4.0.1
	 */
	private $savedPerPage = 0;

	/**
	 * Whether the saved filter of the current AJAX request has a Sort by block (null outside that request).
	 *
	 * @since 4.0.1
	 */
	private $savedHasSort = null;

	/**
	 * Init.
	 *
	 * @version 3.1.7
	 * @since   3.1.7
	 */
	public function init() {
		parent::init();
	}

	/**
	 * resolveTaxonomyFromSlugKey.
	 *
	 * @version 3.1.7
	 * @since   3.1.7
	 */
	private function resolveTaxonomyFromSlugKey( $key ) {
		// Product categories
		if ( strpos( $key, 'wpf_filter_cat_' ) === 0 ) {
			return 'product_cat';
		}

		// Product tag
		if ( strpos( $key, 'product_tag_' ) === 0 ) {
			return 'product_tag';
		}

		// Product brand (taxonomy)
		if ( strpos( $key, 'product_brand_' ) === 0 ) {
			return 'product_brand';
		}
		return false;
	}

	/**
	 * handleSlugFiltersTemplateRedirect.
	 *
	 * @version 3.1.7
	 * @since   3.1.7
	 */
	public function handleSlugFiltersTemplateRedirect( $wp ) {
		if ( is_admin() ) {
			return;
		}

		// Comes from rewrite: /shop-slug/wbw/(.+?) -> wbw_custom_filters
		$slugString = isset( $wp->query_vars['wbw_custom_filters'] ) ? $wp->query_vars['wbw_custom_filters'] : '';
		if ( ! $slugString ) {
			return;
		}

		$segments = explode( '/', trim( $slugString, '/' ) );
		if ( count( $segments ) < 2 ) {
			return;
		}

		$hasFilter     = false;
		$totalSelected = 0;

		for ( $i = 0; $i < count( $segments ); $i += 2 ) {
			$rawKey   = isset( $segments[ $i ] ) ? $segments[ $i ] : '';
			$rawValue = isset( $segments[ $i + 1 ] ) ? $segments[ $i + 1 ] : '';

			$key   = sanitize_key( $rawKey );
			$value = (string) $rawValue;

			if ( ! $key || '' === $value ) {
				continue;
			}

			// 1) Decode value from URL path (handles %7C, %20, etc.)
			$value = rawurldecode( $value );
			$value = str_replace( '+', ' ', $value );

			// 2) Detect delimiter for multi-select: "~", "|", "," or ";"
			$delim = null;
			foreach ( array( '~', '|', ',', ';' ) as $d ) {
				if ( false !== strpos( $value, $d ) ) {
					$delim = $d;
					break;
				}
			}
			$normalizedDelim = ( '~' === $delim ) ? '|' : $delim;
			$parts           = $delim
				? array_filter( array_map( 'trim', explode( $delim, $value ) ) )
				: array( trim( $value ) );

			// 3) Try to resolve as taxonomy (categories, tags, attributes, brands...)
			$taxonomy = $this->resolveTaxonomyFromSlugKey( $key );
			if ( ! $taxonomy && taxonomy_exists( $key ) ) {
				// Key itself is taxonomy name, e.g. "product_cat", "product_tag", "pa_color"
				$taxonomy = $key;
			}
			// 4.0.1: a key that is neither a taxonomy nor one of this plugin's filter parameters is ignored; before, any
			// pair in the address (post_status, posts_per_page, ...) was written into the main query's variables.
			if ( ! $taxonomy && ! WooBeWoo_PF_Woofilters::isFilterRequestKey( $key ) ) {
				continue;
			}

			if ( $taxonomy ) {
				$ids = array();

				foreach ( $parts as $slug ) {
					if ( '' === $slug ) {
						continue;
					}
					$term = get_term_by( 'slug', $slug, $taxonomy );
					if ( $term && ! is_wp_error( $term ) ) {
						$ids[] = (int) $term->term_id;
					}
				}
				// If no valid term was found for this pair – skip it completely
				if ( empty( $ids ) ) {
					continue;
				}
				// Rebuild value as ID list with the same delimiter (or single ID)
				$value = $normalizedDelim ? implode( $normalizedDelim, $ids ) : (string) $ids[0];

				// For main category filter also set helper query var for shop page logic
				if ( 0 === strpos( $key, 'wpf_filter_cat_' ) || 'product_cat' === $key ) {
					set_query_var( 'product_category_id', (int) $ids[0] );
				}
			}
			// Normalize "~" path delimiter back to internal "|" delimiter.
			if ( ! $taxonomy && $normalizedDelim && $delim && $normalizedDelim !== $delim ) {
				$value = implode( $normalizedDelim, $parts );
			}
			// else: non-tax filters (pr_stock, custom fields, etc.) keep decoded values as-is

			// 4) Push into request/query vars so the plugin works as if they were GET params
			$_GET[ $key ]           = $value;
			$_REQUEST[ $key ]       = $value;
			$wp->query_vars[ $key ] = $value;

			$hasFilter = true;

			// 5) Count selections for wpf_count (uses "|" as multi-delimiter)
			$vals           = array_filter( explode( '|', (string) $value ) );
			$totalSelected += count( $vals );
		}

		// 6) Set helper flags like normal query-string filtering does
		if ( $hasFilter ) {
			$_GET['wpf_fbv']           = 1;
			$_REQUEST['wpf_fbv']       = 1;
			$wp->query_vars['wpf_fbv'] = 1;

			if ( $totalSelected > 0 ) {
				$_GET['wpf_count']           = (string) $totalSelected;
				$_REQUEST['wpf_count']       = (string) $totalSelected;
				$wp->query_vars['wpf_count'] = (string) $totalSelected;
			}
		}
	}

	/**
	 * _getShopPageSlug.
	 *
	 * @version 3.1.7
	 * @since   3.1.7
	 */
	public function _getShopPageSlug() {
		$shop_page_id = get_option( 'woocommerce_shop_page_id' );
		return get_post_field( 'post_name', $shop_page_id );
	}

	/**
	 * addQueryVars.
	 *
	 * @version 3.1.7
	 * @since   3.1.7
	 */
	public function addQueryVars( $vars ) {
		$vars[] = 'wbw_custom_filters';
		return $vars;
	}

	/**
	 * _prepareTextLikeSearch.
	 *
	 * @version 3.3.0
	 */
	protected function _prepareTextLikeSearch( $val ) {
		global $wpdb;
		$escaped = esc_sql( $wpdb->esc_like( $val ) );
		$query   = '(title LIKE "%' . $escaped . '%"';
		if ( is_numeric( $val ) ) {
			$query .= ' OR id LIKE "%' . (int) $val . '%"';
		}
		$query .= ')';

		return $query;
	}

	/**
	 * _prepareListForTbl.
	 *
	 * @version 3.4.0
	 */
	public function _prepareListForTbl( $data ) {
		foreach ( $data as $key => $row ) {
			$id        = $row['id'];
			$shortcode = '[' . WPF_SHORTCODE . ' id=' . $id . ']';
			$titleUrl  = '<a href="' . esc_url( $this->getModule()->getEditLink( $id ) ) . '">' . esc_html( $row['title'] ) . '</a>';

			$data[ $key ]['actions']   = '<a href="' . esc_url( $this->getModule()->getEditLink( $id ) ) . '"> <i class="fa fa-fw fa-pencil"></i></a> <a data-filter-id="' . $id . '" class="wpfDuplicateFilter" href="" title="' . esc_attr__( 'Duplicate filter', 'woo-product-filter' ) . '"><i class="fa fa-fw fa-clone"></i></a>';
			$data[ $key ]['shortcode'] = $shortcode;
			$data[ $key ]['title']     = WooBeWoo_PF_Dispatcher::applyFilters( 'prepareFilterListTitle', $titleUrl, $row );
		}
		return $data;
	}

	/**
	 * woobewoo_pf_draw_filter_ajax.
	 *
	 * @since 3.4.6
	 */
	public function woobewoo_pf_draw_filter_ajax() {
		WooBeWoo_PF_Req::verifyRequest(); // 4.0.0: nonce + manage_options on every admin AJAX handler.
		$res  = new WooBeWoo_PF_Response();
		$data = WooBeWoo_PF_Req::get( 'post' );
		if ( isset( $data ) && $data ) {
			if ( ! empty( $data['settings']['filters']['order'] ) ) {
				$metaKeys = $this->getDataFilterMetaKeys( $data['settings']['filters']['order'] );
				if ( count( $metaKeys ) > 0 ) {
					WooBeWoo_PF_Frame::_()->getModule( 'meta' )->calcNeededMetaValues();
				}
			}

			$html = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getView()->renderHtml( $data );

			$res->setHtml( $html );
		} else {
			$res->pushError( $this->getModule( 'woofilters' )->getErrors() );
		}

		$res->ajaxExec();
	}

	/**
	 * woobewoo_pf_save.
	 *
	 * @version 3.4.0
	 */
	public function woobewoo_pf_save() {
		// 4.0.1: the nonce and capability check comes first; the cache purge below used to run before it.
		WooBeWoo_PF_Req::verifyRequest();

		if ( is_plugin_active( 'litespeed-cache/litespeed-cache.php' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}

		if ( is_plugin_active( 'wp-rocket/wp-rocket.php' ) && function_exists( 'rocket_clean_domain' ) ) {
			if ( WooBeWoo_PF_Frame::_()->getModule( 'options' )->get( 'disable_clean_rocket_cache' ) != 1 ) {
				rocket_clean_domain();
			}
		}

		$res = new WooBeWoo_PF_Response();
		$id  = $this->getModel( 'woofilters' )->save( WooBeWoo_PF_Req::get( 'post' ) );
		if ( false != $id ) {
			$res->addMessage( esc_html__( 'Done', 'woo-product-filter' ) );
			$res->addData( 'edit_link', $this->getModule()->getEditLink( $id ) );
			$filter   = $this->getModel( 'woofilters' )->getById( $id );
			$settings = woobewoo_pf_decode_settings( $filter['setting_data'] );
			$res->addData( 'filter', $filter );
			$res->addData( 'filterSettings', $settings );
			// 4.1.4: the real number of saved versions (a save adds 0-2, the list keeps 30) and the builder's label.
			$versions = $this->getModel( 'versions' );
			$count    = $versions && method_exists( $versions, 'countForFilter' ) ? (int) $versions->countForFilter( $id ) : 0;
			$res->addData( 'versions', $count );
			/* translators: %d: number of versions */
			$res->addData( 'historyLabel', sprintf( __( 'History (%d)', 'woo-product-filter' ), $count ) );
		} else {
			$res->pushError( $this->getModel( 'woofilters' )->getErrors() );
		}

		return $res->ajaxExec();
	}

	/**
	 * woobewoo_pf_save_category_label.
	 *
	 * @version 3.4.0
	 * @since   3.1.7
	 */
	public function woobewoo_pf_save_category_label() {
		WooBeWoo_PF_Req::verifyRequest();
		$term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$label   = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';  // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $term_id || $label === '' ) {
			wp_send_json_error( __( 'Invalid data', 'woo-product-filter' ) );
		}
		$map             = get_option( 'wpf_category_custom_labels', array() );
		$map[ $term_id ] = $label;
		update_option( 'wpf_category_custom_labels', $map, false );

		wp_send_json_success(
			array(
				'term_id' => $term_id,
				'label'   => $label,
			)
		);
	}

	/**
	 * Version history of a filter (4.0.0).
	 */
	public function woobewoo_pf_versions_list() {
		WooBeWoo_PF_Req::verifyRequest();
		$res      = new WooBeWoo_PF_Response();
		$filterId = absint( WooBeWoo_PF_Req::getVar( 'filter_id', 'post' ) );
		if ( ! $filterId ) {
			$res->pushError( esc_html__( 'Invalid ID', 'woo-product-filter' ) );
			return $res->ajaxExec();
		}
		$res->addData( 'filter_id', $filterId );
		$res->addData( 'versions', $this->getModel( 'versions' )->listForFilter( $filterId ) );
		return $res->ajaxExec();
	}

	/**
	 * Restore a version (creates a new version of the current state first) (4.0.0).
	 */
	public function woobewoo_pf_versions_restore() {
		WooBeWoo_PF_Req::verifyRequest();
		$res       = new WooBeWoo_PF_Response();
		$versionId = absint( WooBeWoo_PF_Req::getVar( 'version_id', 'post' ) );
		$filterId  = $versionId ? $this->getModel( 'versions' )->restore( $versionId ) : false;
		if ( $filterId ) {
			$res->addMessage( esc_html__( 'Restored.', 'woo-product-filter' ) );
			$res->addData( 'filter_id', $filterId );
			$res->addData( 'edit_link', $this->getModule()->getEditLink( $filterId ) );
			$res->addData( 'versions', $this->getModel( 'versions' )->listForFilter( $filterId ) );
		} else {
			$res->pushError( $this->getModel( 'versions' )->getErrors() );
		}
		return $res->ajaxExec();
	}

	/**
	 * Remove several filters and their version history (4.0.0 override).
	 */
	public function woobewoo_pf_remove_group() {
		WooBeWoo_PF_Req::verifyRequest();
		$this->getModel( 'versions' )->deleteForFilters( WooBeWoo_PF_Req::getVar( 'listIds', 'post' ) );
		return parent::woobewoo_pf_remove_group();
	}

	/**
	 * woobewoo_pf_delete_by_id.
	 *
	 * @version 4.0.0
	 */
	public function woobewoo_pf_delete_by_id() {
		WooBeWoo_PF_Req::verifyRequest();

		$res = new WooBeWoo_PF_Response();
		$this->getModel( 'versions' )->deleteForFilters( array( WooBeWoo_PF_Req::getVar( 'id', 'post' ) ) );

		if ( $this->getModel( 'woofilters' )->delete( WooBeWoo_PF_Req::get( 'post' ) ) != false ) {
			$res->addMessage( esc_html__( 'Done', 'woo-product-filter' ) );
		} else {
			$res->pushError( $this->getModel( 'woofilters' )->getErrors() );
		}

		return $res->ajaxExec();
	}

	/**
	 * "Switch off" / "Switch on" on the filter card (4.1.0): a normal save of `wbw_off`, so History records and
	 * undoes it. An off filter prints nowhere on the storefront (WooBeWoo_PF_Woofilters::getRenderMode()) and the
	 * 4.0 engine neither picks it for a page nor answers its JSON requests (WooBeWoo_PF_Frontend4::is_off()).
	 *
	 * @since 4.1.0
	 */
	public function woobewoo_pf_toggle_filter() {
		WooBeWoo_PF_Req::verifyRequest(); // nonce + manage_options
		$res   = new WooBeWoo_PF_Response();
		$id    = absint( WooBeWoo_PF_Req::getVar( 'id', 'post' ) );
		$off   = '1' === (string) WooBeWoo_PF_Req::getVar( 'off', 'post' );
		$model = $this->getModel( 'woofilters' );
		$row   = $id ? $model->getById( $id ) : null;
		if ( empty( $row ) ) {
			$res->pushError( esc_html__( 'Filter not found', 'woo-product-filter' ) );
			return $res->ajaxExec();
		}
		$data = woobewoo_pf_decode_settings( $row['setting_data'] );
		$s    = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		if ( $off ) {
			$s['wbw_off'] = '1';
		} else {
			unset( $s['wbw_off'] );
		}
		if ( $model->save( array( 'id' => $id, 'title' => (string) $row['title'], 'settings' => $s ) ) ) {
			$res->addData( 'off', $off ? 1 : 0 );
			$res->addMessage( $off ? esc_html__( 'Switched off', 'woo-product-filter' ) : esc_html__( 'Switched on', 'woo-product-filter' ) );
		} else {
			$res->pushError( $model->getErrors() );
		}
		return $res->ajaxExec();
	}

	/**
	 * Export filters as JSON (Free, 4.0.0): the same `wpf-filters/1` file Pro's `woobewoo_pf_export_group`
	 * writes and both import paths read (ids in listIds[], the JSON text in data.tables), so files move
	 * between Free and Pro stores unchanged. Rendered when Pro has not registered its own export handler
	 * on `woobewoo_pf_filters_import_export`.
	 *
	 * @since 4.0.0
	 */
	public function woobewoo_pf_export_filters() {
		WooBeWoo_PF_Req::verifyRequest(); // nonce + manage_options
		$res = new WooBeWoo_PF_Response();
		$ids = WooBeWoo_PF_Req::getVar( 'listIds', 'post' );
		if ( ! is_array( $ids ) ) {
			$ids = array( $ids );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			$res->pushError( esc_html__( 'Pick at least one filter to export.', 'woo-product-filter' ) );
			return $res->ajaxExec();
		}
		$rows = array();
		foreach ( $ids as $id ) {
			$row = WooBeWoo_PF_Db::get( 'SELECT id, title, setting_data, is_stats, meta_keys FROM `@__filters` WHERE id = %d', 'row', ARRAY_A, array( (int) $id ) );
			if ( ! $row ) {
				continue;
			}
			$settings = woobewoo_pf_decode_settings( $row['setting_data'] );
			if ( ! is_array( $settings ) || ! isset( $settings['settings'] ) || ! is_array( $settings['settings'] ) ) {
				$settings = array( 'settings' => array() );
			}
			// A filter with no stored engine runs on the one engine_of() resolves (classic for filters from 3.x);
			// the file names it, so the imported copy looks the same on the shop (same rule as Pro's export).
			if ( ( ! isset( $settings['settings']['frontend_engine'] ) || '' === $settings['settings']['frontend_engine'] ) && class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
				$settings['settings']['frontend_engine'] = WooBeWoo_PF_Frontend4::engine_of( (int) $row['id'], $settings );
			}
			$rows[] = array(
				'title'     => (string) $row['title'],
				'settings'  => $settings['settings'],
				'is_stats'  => (int) $row['is_stats'],
				'meta_keys' => (string) $row['meta_keys'],
			);
		}
		if ( empty( $rows ) ) {
			$res->pushError( esc_html__( 'No filter with these ids.', 'woo-product-filter' ) );
			return $res->ajaxExec();
		}
		$json = wp_json_encode(
			array(
				'format'   => 'wpf-filters/1',
				'version'  => WPF_VERSION,
				'site'     => home_url( '/' ),
				'exported' => gmdate( 'c' ),
				'filters'  => $rows,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		$res->addData( 'tables', $json );
		$res->addData( 'count', count( $rows ) );
		$res->addData( 'fileName', 'wpf-filters-export.json' );
		return $res->ajaxExec();
	}

	/**
	 * createTable.
	 *
	 * @version 3.4.0
	 */
	public function createTable() {
		WooBeWoo_PF_Req::verifyRequest();

		$res = new WooBeWoo_PF_Response();
		$id  = $this->getModel( 'woofilters' )->save( WooBeWoo_PF_Req::get( 'post' ) );
		if ( false != $id ) {
			$res->addMessage( esc_html__( 'Done', 'woo-product-filter' ) );
			$res->addData( 'edit_link', $this->getModule()->getEditLink( $id ) );
			$filter   = $this->getModel( 'woofilters' )->getById( $id );
			$settings = woobewoo_pf_decode_settings( $filter['setting_data'] );
			$res->addData( 'filter', $filter );
			$res->addData( 'filterSettings', $settings );
		} else {
			$res->pushError( $this->getModel( 'woofilters' )->getErrors() );
		}
		return $res->ajaxExec();
	}

	/**
	 * woobewoo_pf_filters_frontend.
	 *
	 * @version 3.4.8
	 */
	/**
	 * 4.2.0: true for a taxonomy a shopper can filter products by. The rule is WooBeWoo_PF_Woofilters::shopperTaxonomy().
	 *
	 * @since 4.2.0
	 */
	public static function shopperTaxonomy( $tax, $archive = false ) {
		return WooBeWoo_PF_Woofilters::shopperTaxonomy( $tax, $archive );
	}

	public function woobewoo_pf_filters_frontend() {
		check_ajax_referer( 'woobewoo_pf_filter_action', 'woobewoo_pf_filter_nonce' );

		$res = new WooBeWoo_PF_Response();

		$params = WooBeWoo_PF_Req::get( 'post' );

		$filtersDataBackend          = WooBeWoo_PF_Utils::jsonDecode( $params['filtersDataBackend'] );
		$queryvars                   = WooBeWoo_PF_Utils::jsonDecode( $params['queryvars'] );
		$filterSettings              = WooBeWoo_PF_Utils::jsonDecode( $params['filterSettings'] );
		$generalSettings             = WooBeWoo_PF_Utils::jsonDecode( $params['generalSettings'] );
		$woocommerceSettings         = WooBeWoo_PF_Utils::jsonDecode( $params['woocommerceSettings'] );
		$shortcodeAttr               = isset( $params['shortcodeAttr'] ) ? WooBeWoo_PF_Utils::jsonDecode( $params['shortcodeAttr'] ) : array();
		$filtersDataBackend          = is_array( $filtersDataBackend ) ? $filtersDataBackend : array();
		$queryvars                   = is_array( $queryvars ) ? $queryvars : array();
		$filterSettings              = $this->secureFilterSettings( is_array( $filterSettings ) ? $filterSettings : array() );
		$curUrl                      = esc_url_raw( wp_unslash( $_POST['currenturl'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$queryvars['posts_per_page'] = isset( $filterSettings['count_product_shop'] ) && ! empty( $filterSettings['count_product_shop'] ) ? $filterSettings['count_product_shop'] : $queryvars['posts_per_page'];
		$use_category_filtration     = isset( $filterSettings['use_category_filtration'] ) ? $filterSettings['use_category_filtration'] : 1;
		$onlyStatistics              = isset( $params['only_statistics'] );
		$onlyFilterRecount           = $onlyStatistics || isset( $params['only_recound'] );
		$synchroFilterId             = ! empty( $params['synchro_filter_id'] ) ? sanitize_html_class( $params['synchro_filter_id'] ) : '';

		if ( $onlyStatistics ) {
			$filterSettings['only_have_found'] = true;
			$filterSettings['filter_recount']  = 0;
		}

		foreach ( $filtersDataBackend as $key => $filteringSettings ) {
			if ( 'wpfCategory' == $filteringSettings['id'] ) {
				$filterOrder = array_search( $filteringSettings['uniqId'], array_column( $generalSettings, 'uniqId' ) );
				if ( ! empty( $filterOrder ) ) {
					$logicHierarchical   = $generalSettings[ $filterOrder ]['settings']['f_multi_logic_hierarchical'];
					$isHierarchical      = $generalSettings[ $filterOrder ]['settings']['f_show_hierarchical'];
					$type                = $generalSettings[ $filterOrder ]['settings']['f_frontend_type'];
					$isLogicHierarchical = ( $isHierarchical && in_array( $type, array( 'text', 'multi' ) ) );

					if ( $isLogicHierarchical && 'child' == $logicHierarchical ) {
						$filtersDataBackend[ $key ]['settings'] = $this->getModule()->exludeParentTems( $filtersDataBackend[ $key ]['settings'], 'product_cat' );
					} elseif ( $isLogicHierarchical && 'parent' == $logicHierarchical ) {
						$filtersDataBackend[ $key ]['settings'] = $this->getModule()->exludeChildTems( $filtersDataBackend[ $key ]['settings'], 'product_cat' );
					}
				}
			}
		}

		if ( ! $onlyFilterRecount && class_exists( 'Astra_Theme_Options' ) && class_exists( 'WP' ) ) {
			global $wp;
			if ( is_object( $wp ) ) {
				$wp->main();
			}
		}

		$args = $this->createArgsForFilteringBySettings( $filtersDataBackend, $queryvars, $filterSettings, $generalSettings, $woocommerceSettings, $shortcodeAttr );
		if ( isset( $args['posts_per_page'] ) && $args['posts_per_page'] > 0 ) {
			$queryvars['posts_per_page'] = $args['posts_per_page'];
		}
		$parts    = wp_parse_url( $curUrl );
		$urlQuery = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $urlQuery );
			$urlQuery = WooBeWoo_PF_Req::textParams( $urlQuery ); // 4.2.0
			if ( ! empty( $urlQuery['s'] ) && is_string( $urlQuery['s'] ) ) {
				$args['s'] = $urlQuery['s'];
			}
		}

		if ( isset( $urlQuery['product_view'] ) ) {
			$_GET['product_view']     = $urlQuery['product_view'];
			$_REQUEST['product_view'] = $urlQuery['product_view'];
		}

		$categoryHtml    = '';
		$productsHtml    = '';
		$paginationHtml  = '';
		$paginationLeer  = '';
		$resultCountHtml = '';
		$loopStart       = '';

		if ( ! $onlyFilterRecount ) {

			WooBeWoo_PF_Dispatcher::doAction( 'beforeFiltersFrontend', $filtersDataBackend );

			$paged = empty( $queryvars['paged'] ) ? 1 : $queryvars['paged'];
			if ( empty( $params['runbyload'] ) && empty( $queryvars['pagination'] ) ) {
				$paged = 1;
			}
			if ( ! empty( $queryvars['posts_per_row'] ) ) {
				$customNums = $queryvars['posts_per_row'];
				global $woocommerce_loop;
				// needed for some themes, that check this property first
				$woocommerce_loop['columns'] = $customNums; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
				add_filter(
					'loop_shop_columns', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
					function ( $num ) use ( $customNums ) {
						return $customNums;
					},
					999
				);
			}
			$args['paged'] = $paged;

			// 4.0.1: keep the page size within what the shop and the saved filter allow.
			$args['posts_per_page']      = $this->safePerPage( isset( $args['posts_per_page'] ) ? $args['posts_per_page'] : $queryvars['posts_per_page'] );
			$queryvars['posts_per_page'] = $args['posts_per_page'];

			// other plugin compatibility
			class_exists( 'WC_pif' ) && add_filter( 'post_class', array( $this->getModule(), 'WC_pif_product_has_gallery' ) );
			class_exists( 'YITH_Request_Quote' ) && add_filter( 'woocommerce_loop_add_to_cart_link', array( $this->getModule(), 'YITH_hide_add_to_cart_loop' ), 10, 2 );

			if ( class_exists( 'Iconic_WSSV_Query' ) ) {
				$args = $this->getModule()->Iconic_Wssv_Query_Args( $args );
			}

			if ( function_exists( 'kute_boutique_woocommerce_setup_loop' ) ) {
				kute_boutique_woocommerce_setup_loop();
			}
		}

		// Prepare params for WooCommerce Shop and Category template variants.
		$shopPageId           = wc_get_page_id( 'shop' );
		$currentPageId        = isset( $queryvars['page_id'] ) ? $queryvars['page_id'] : 0;
		$allProductsFiltering = isset( $filterSettings['all_products_filtering'] ) && $filterSettings['all_products_filtering'];
		$categoryPageId       = isset( $queryvars['product_category_id'] ) && ! $allProductsFiltering ? $queryvars['product_category_id'] : false;

		$calcParentCategory = null;
		$showProducts       = true;

		$is_filter_category_selected = false;
		if ( ! empty( $parts['query'] ) && $use_category_filtration ) {
			if ( ! $categoryPageId && preg_match( '/wpf_filter_cat_(\d+)=([^&]+)/', $parts['query'], $matches ) ) {
				$categoryPageId = (int) $matches[2];
			}
			if ( $categoryPageId ) {
				$is_filter_category_selected = true;
			}
		}

		if ( ! isset( $parts['query'] ) || '' === $parts['query'] || 'wpf_fbv=1' === $parts['query'] || $is_filter_category_selected ) {
			if ( $shopPageId == $currentPageId && ! $is_filter_category_selected ) {
				$pageDisplay = get_option( 'woocommerce_shop_page_display', '' );
				if ( 'subcategories' == $pageDisplay || 'both' == $pageDisplay ) {
					$calcParentCategory = 0;
					if ( 'subcategories' == $pageDisplay ) {
						$showProducts = false;
					}
				}
			} elseif ( $categoryPageId ) {
				$archiveDisplay = get_term_meta( $categoryPageId, 'display_type', true );
				if ( '' === $archiveDisplay ) {
					$archiveDisplay = get_option( 'woocommerce_category_archive_display', '' );
				}

				$termProductCategory = get_term_by( 'id', $categoryPageId, 'product_cat' );

				if ( $termProductCategory && ( 'subcategories' === $archiveDisplay || 'both' === $archiveDisplay ) ) {
					$calcParentCategory = $termProductCategory->term_id;
					if ( 'subcategories' === $archiveDisplay ) {
						$showProducts = false;
					}
				}
			}
		}
		$recount                  = isset( $filterSettings['filter_recount'] ) && $filterSettings['filter_recount'];
		$removeActions            = isset( $filterSettings['remove_actions'] ) && $filterSettings['remove_actions'];
		$filteringVariations      = $filterSettings['filtering_by_variations'] ?? false;
		$displayProductVariations = (
			$filteringVariations &&
			isset( $filterSettings['display_product_variations'] ) &&
			$filterSettings['display_product_variations']
		);
		$wpfFId                   = ! empty( $filterSettings['wpf_fid'] ) ? absint( $filterSettings['wpf_fid'] ) : 0;

		if ( $removeActions ) {
			remove_all_filters( 'posts_orderby' );
			remove_all_filters( 'pre_get_posts' );
			remove_all_filters( 'wpv_action_apply_archive_query_settings' );
			if ( $onlyFilterRecount ) {
				remove_all_filters( 'posts_clauses' );
			}
		}

		$module     = $this->getModule();
		$taxonomies = $module->getFilterTaxonomies( $generalSettings, ! is_null( $calcParentCategory ), $filterSettings, true, $urlQuery );
		if ( ! $recount ) {
			$taxonomies['count'] = array();
		}
		if ( WooBeWoo_PF_Frame::_()->proVersionCompare( '1.4.8' ) ) {
			$args = $module->addBeforeFiltersFrontendArgs( $args, $filterSettings, $urlQuery );
		} else {
			$args = WooBeWoo_PF_Dispatcher::applyFilters( 'beforeFilterExistsTerms', $args, $filterSettings, $urlQuery );
		}
		$filterItems = $module->getFilterExistsItems( $args, $taxonomies, $calcParentCategory, $categoryPageId, $generalSettings, true, $filterSettings, array(), $urlQuery );
		if ( $onlyStatistics ) {
			$isFound = empty( $filterItems['have_posts'] ) ? 0 : 1;
			WooBeWoo_PF_Dispatcher::doAction( 'saveStatistics', $isFound );
			return $res->ajaxExec();
		}

		if ( false !== $filterItems ) {
			$openOneByOne                = isset( $filterSettings['open_one_by_one'] ) ? $filterSettings['open_one_by_one'] : 0;
			$displayOnlyChildrenCategory = isset( $filterSettings['display_only_children_category'] ) ? $filterSettings['display_only_children_category'] : 0;

			if ( $openOneByOne && $displayOnlyChildrenCategory ) {
				$optionsHtml = $this->getOptionsHtml( $filterItems['exists'], $generalSettings );
			}
		}

		if ( ! $onlyFilterRecount ) {
			if ( class_exists( 'qib_settings' ) ) {
				do_action( 'template_redirect' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			}
			$categoryIn = isset( $filterItems['categories'] ) ? $filterItems['categories'] : array();
			if ( count( $categoryIn ) > 0 && $use_category_filtration ) {
				ob_start();
				$catIds = array_keys( $categoryIn );
				$cats   = get_terms(
					array(
						'taxonomy' => 'product_cat',
						'include'  => $catIds,
					)
				);
				foreach ( $cats as $category ) {
					$cnt             = $categoryIn[ $category->term_id ];
					$category->count = $cnt;
					wc_get_template( 'content-product_cat.php', array( 'category' => $category ) );
				}
				$categoryHtml .= ob_get_clean();
			}

			$loopFoundPost = 0;
			if ( $showProducts || empty( $categoryHtml ) ) {

				// get products
				if ( WooBeWoo_PF_Frame::_()->proVersionCompare( '1.4.8' ) ) {
					// $loop = new WP_Query($module->addBeforeFiltersFrontendArgs($args, $filterSettings));
					$loop = new WP_Query( $args );
				} else {
					$loop = new WP_Query( WooBeWoo_PF_Dispatcher::applyFilters( 'beforeFiltersFrontendArgs', $args, $filterSettings ) );
				}
				if ( $displayProductVariations ) {
					WooBeWoo_PF_Dispatcher::doAction( 'beforeLoopVariations', $filterSettings );
				}
				$loopFoundPost = $loop->found_posts;
				if ( $loop->have_posts() ) {
					ob_start();
					while ( $loop->have_posts() ) :
						$loop->the_post();
						if ( $displayProductVariations ) {
							WooBeWoo_PF_Dispatcher::doAction( 'beforeDisplayProduct', $args );
						}

						wc_get_template_part( 'content', 'product' );
					endwhile;
					$productsHtml = ob_get_clean();
					if ( empty( $productsHtml ) ) {
						$productsHtml = ' <div class="no-products-found">' . esc_html( $filterSettings['text_no_products'] ?? '' ) . '</div>';
					}
				} else {
					$productsHtml = ' <div class="no-products-found">' . esc_html( $filterSettings['text_no_products'] ?? '' ) . '</div>';
				}
			}

			ob_start();
			wc_get_template( 'loop/loop-start.php' );

			$loopStart = ob_get_clean();

			// get result count
			ob_start();
			$args = array(
				'total'     => $loopFoundPost,
				'per_page'  => $queryvars['posts_per_page'],
				'current'   => $paged,
				'orderedby' => '',
			);
			wc_get_template( 'loop/result-count.php', $args );
			$resultCountHtml = ob_get_clean();

			// get pagination
			ob_start();
			$base = isset( $queryvars['base'] ) && is_string( $queryvars['base'] ) ? $queryvars['base'] : ''; // 4.2.0: a request that is not the filter's own script

			// get query params
			$curUrl = explode( '?', $curUrl );
			$curUrl = isset( $curUrl[1] ) ? remove_query_arg( 'product-page', $curUrl[1] ) : '';// wpf-page=1';

			$format = isset( $queryvars['format'] ) && is_string( $queryvars['format'] ) ? $queryvars['format'] : '';

			// add quary params to base url
			$fullBaseUrl = $base . ( strpos( $base, '?' ) === false ? '?wpf_filtered=1&' : '&' ) . $curUrl;

			// add pagination query to base url
			$paginateType = isset( $queryvars['paginate_type'] ) && is_string( $queryvars['paginate_type'] ) ? $queryvars['paginate_type'] : '';
			$paginateBase = isset( $queryvars['paginate_base'] ) && is_string( $queryvars['paginate_base'] ) ? $queryvars['paginate_base'] : '';

			if ( 'query' === $paginateType || ( 'shortcode' === $paginateType && '' !== $paginateBase && strpos( $fullBaseUrl, $paginateBase ) === false ) ) {
				$fullBaseUrl .= ( strpos( $fullBaseUrl, '?' ) === false ? '?' : '&' ) . $paginateBase . '=%#%';
			}

			$total = ceil( $loopFoundPost / $queryvars['posts_per_page'] );
			// after filtering we always start from 1 page
			$args  = array(
				'base'      => $fullBaseUrl,
				'format'    => $format,
				'add_args'  => false,
				'current'   => $paged, // 1,//$queryvars['paged'],
				'total'     => $total,
				'prev_text' => '&larr;',
				'next_text' => '&rarr;',
				'type'      => 'list',
				'end_size'  => 3,
				'mid_size'  => 3,
			);
			$theme = wp_get_theme();
			if ( $theme instanceof WP_Theme ) {

				$themeName = ( '' !== $theme['Parent Theme'] ) ? $theme['Parent Theme'] : $theme['Name'];

				switch ( $themeName ) {
					case 'Impreza':
						$args['before_page_number'] = '<span>';
						$args['after_page_number']  = '</span>';
						unset( $args['type'] );
						$links = paginate_links( $args );
						WooBeWoo_PF_Html::echoEscapedHtml( _navigation_markup( $links, 'pagination', '' ) );
						break;
					case 'Themify Ultra':
						$args['before_page_number'] = '<span>';
						$args['after_page_number']  = '</span>';
						unset( $args['type'] );
						$links = paginate_links( $args );
						WooBeWoo_PF_Html::echoEscapedHtml( '<div class="pagenav tf_clear tf_box tf_textr tf_clearfix">' . $links . '</div>' );
						break;
					default:
						wc_get_template( 'loop/pagination.php', $args );
						break;
				}
			}

			$paginationHtml = ob_get_clean();
			wp_reset_postdata();

			add_filter(
				'primer_wc_pagination_args',
				function ( $arg ) use ( $fullBaseUrl ) {
					$arg['base'] = $fullBaseUrl;
					return $arg;
				}
			);
			if ( empty( $paginationHtml ) ) {
				ob_start();
				$args['current'] = 1;
				$args['total']   = 2;
				wc_get_template( 'loop/pagination.php', $args );
				$paginationLeer = ob_get_clean();
				wp_reset_postdata();
				if ( empty( $paginationLeer ) ) {
					$args['current'] = $paged;
					$args['total']   = $total;
					ob_start();
					global $wp_query;
					$wp_query->max_num_pages = $total;
					wc_get_template( 'loop/pagination.php', $args );
					$paginationHtml = ob_get_clean();
					wp_reset_postdata();
					if ( empty( $paginationHtml ) ) {
						$args['current'] = 1;
						$args['total']   = 2;
						ob_start();
						$wp_query->max_num_pages = 2;
						wc_get_template( 'loop/pagination.php', $args );
						$paginationLeer = ob_get_clean();
					}
				}
			}
		}

		$prices = array();

		if ( isset( $filterItems['existsPrices'] ) ) {
			$filteredPrices          = $filterItems['existsPrices'];
			$prices['wpf_max_price'] = $filteredPrices->wpfMaxPrice;
			$prices['wpf_min_price'] = $filteredPrices->wpfMinPrice;
		}

		$beforeProductHtml = WooBeWoo_PF_Dispatcher::applyFilters( 'productLoopStart', '', $generalSettings, $urlQuery );
		if ( '' !== $beforeProductHtml ) {
			$res->addData( 'beforeProductHtml', $beforeProductHtml );
		}
		$res->addData( 'categoryHtml', $categoryHtml );
		$res->addData( 'productHtml', $productsHtml );
		$res->addData( 'paginationHtml', $paginationHtml );
		$res->addData( 'resultCountHtml', $resultCountHtml );
		$res->addData( 'loopStartHtml', $loopStart );
		$res->addData( 'paginationLeerHtml', $paginationLeer );
		$res->addData( 'prices', $prices );
		$res->addData( 'fid', $wpfFId );

		// Data required for client-side updates.
		$state = array(
			// 4.0.1: getFilterExistsItems() returns false when the filter has no taxonomy blocks; send null as before, without the PHP warning.
			'exists'      => ( is_array( $filterItems ) && isset( $filterItems['exists'] ) ) ? $filterItems['exists'] : null,
			'existsUsers' => ( is_array( $filterItems ) && isset( $filterItems['existsUsers'] ) ) ? $filterItems['existsUsers'] : null,
			'recount'     => $recount,
			'synchroId'   => $synchroFilterId,
			'fid'         => $wpfFId,
			'havePosts'   => ! empty( $filterItems['have_posts'] ),
		);
		if ( ! empty( $prices['wpf_max_price'] ) ) {
			$state['prices'] = $prices;
		}
		$res->addData( 'filter_state', $state );

		if ( isset( $optionsHtml ) ) {
			$res->addData( 'optionsHtml', $optionsHtml );
		}

		return $res->ajaxExec();
	}

	/**
	 * getOptionsHtml.
	 *
	 * @version 3.1.8
	 */
	public function getOptionsHtml( &$exists, $generalSettings ) {
		$optionsHtml = array();

		foreach ( $exists as $key => $value ) {
			if ( substr( $key, -13 ) === '_hierarchical' ) {
				$taxonomy = substr( $key, 0, -13 );

				$allTermIds = array();

				foreach ( $value as $levelTerms ) {
					$allTermIds = array_merge( $allTermIds, array_keys( $levelTerms ) );
				}

				if ( ! empty( $allTermIds ) ) {
					$terms = get_terms(
						array(
							'taxonomy'   => $taxonomy,
							'include'    => $allTermIds,
							'hide_empty' => false,
						)
					);

					$termsById = array();
					if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
						foreach ( $terms as $term ) {
							$termsById[ $term->term_id ] = $term;
						}
					}

					foreach ( $value as $level => $levelTerms ) {
						if ( ! isset( $optionsHtml[ $level ] ) ) {
							$text                  = esc_html(
								$generalSettings[ $level ]['settings']['f_dropdown_first_option_text'] ??
								__( 'Select all', 'woo-product-filter' )
							);
							$optionsHtml[ $level ] = '<option value="" data-slug="">' . $text . '</option>';
						}

						foreach ( $levelTerms as $termId => $count ) {
							if ( isset( $termsById[ $termId ] ) ) {
								$term     = $termsById[ $termId ];
								// 4.0.2: entities decoded and tags stripped first; the storefront script writes this name back into the page.
								// 4.0.2: double_encode, so a double-encoded name cannot come back as markup after the browser decodes the attribute.
								$termName = htmlspecialchars( wp_strip_all_tags( html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' ) ), ENT_QUOTES, 'UTF-8', true );
								$termSlug = esc_attr( $term->slug );

								$optionsHtml[ $level ] .= '<option data-term-name="' . $termName . '" ' .
									'value="' . $termId . '" ' .
									'data-term-slug="' . $termSlug . '" ' .
									'data-count="' . $count . '" ' .
									'data-term-id="' . $termId . '" ' .
									'data-slug="' . $termSlug . '" ' .
									'data-img="" style="">' . $termName . ' </option>';
							}
						}
					}
				}

				unset( $exists[ $key ] );
			}
		}

		return $optionsHtml;
	}

	/**
	 * woobewoo_pf_get_taxonomy_terms.
	 *
	 * @version 3.4.0
	 */
	/**
	 * 4.1.2: the builder's "Only these choices" picker: id, name (with the parent path) and product count of every
	 * term of one product taxonomy, so owners pick by name, not by id.
	 *
	 * @since 4.1.2
	 */
	public function woobewoo_pf_builder_terms() {
		WooBeWoo_PF_Req::verifyRequest();
		$res      = new WooBeWoo_PF_Response();
		$taxonomy = sanitize_key( (string) WooBeWoo_PF_Req::getVar( 'taxonomy' ) );
		if ( ! in_array( $taxonomy, array( 'product_cat', 'product_tag', 'product_brand', 'pwb-brand' ), true ) || ! taxonomy_exists( $taxonomy ) ) {
			$res->pushError( __( 'Unknown list.', 'woo-product-filter' ) );
			return $res->ajaxExec();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 3000,
				'orderby'    => 'name',
			)
		);
		$out = array();
		if ( ! is_wp_error( $terms ) ) {
			$names   = array();
			$parents = array();
			foreach ( $terms as $t ) {
				$names[ $t->term_id ]   = $t->name;
				$parents[ $t->term_id ] = (int) $t->parent;
			}
			foreach ( $terms as $t ) {
				$path = array( $t->name );
				$up   = (int) $t->parent;
				for ( $i = 0; $up && $i < 5 && isset( $names[ $up ] ); $i++ ) {
					array_unshift( $path, $names[ $up ] );
					$up = $parents[ $up ];
				}
				$out[] = array(
					'id'    => (int) $t->term_id,
					'name'  => html_entity_decode( implode( ' › ', $path ), ENT_QUOTES, 'UTF-8' ),
					'count' => (int) $t->count,
				);
			}
			usort(
				$out,
				function ( $a, $b ) {
					return strnatcasecmp( $a['name'], $b['name'] );
				}
			);
		}
		$res->addData( 'terms', $out );
		return $res->ajaxExec();
	}

	public function woobewoo_pf_get_taxonomy_terms() {
		WooBeWoo_PF_Req::verifyRequest(); // 4.0.0: nonce + manage_options on every admin AJAX handler.
		$res   = new WooBeWoo_PF_Response();
		$slug  = WooBeWoo_PF_Req::getVar( 'slug' );
		$terms = array();
		$keys  = array();
		if ( ! is_null( $slug ) ) {
			$terms = $this->getModule()->getAttributeTerms( $slug );
			$keys  = array_keys( $terms );
		}
		$res->addData( 'terms', htmlentities( WooBeWoo_PF_Utils::jsonEncode( $terms ), ENT_COMPAT ) );
		$res->addData( 'keys', htmlentities( WooBeWoo_PF_Utils::jsonEncode( $keys ), ENT_COMPAT ) );
		return $res->ajaxExec();
	}

	/**
	 * Create args for WP_Query.
	 *
	 * @version 3.4.7
	 *
	 * @param array $filtersDataBackend Filters arranged with filtering order with some specific filtering data in it
	 * @param array $queryvars Query filtering variables
	 * @param array $filterSettings Some filter block settings
	 * @param array $generalSettings Filters arranged with filtering order with all filter settings
	 * @param array $woocommerceSettings If we do not have own filtering result we must take it from woocommerce if they are set
	 *
	 * @return array
	 */
	/**
	 * 4.0.1: settings that widen the query (private products, the third-party prefilter) come from the saved filter
	 * (wpf_filter_id), not from the request; the prefilter is accepted only with the signature printed by the server
	 * (see WooBeWoo_PF_Woofilters::defaultQuerySig()).
	 *
	 * @since 4.0.1
	 */
	private function secureFilterSettings( $filterSettings ) {
		$saved    = array();
		$filterId = isset( $_POST['wpf_filter_id'] ) ? absint( wp_unslash( $_POST['wpf_filter_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the caller.
		if ( $filterId ) {
			$row = $this->getModule()->getModel( 'woofilters' )->getById( $filterId );
			if ( $row && ! empty( $row['setting_data'] ) ) {
				$decoded = woobewoo_pf_decode_settings( $row['setting_data'] );
				$saved   = ( isset( $decoded['settings'] ) && is_array( $decoded['settings'] ) ) ? $decoded['settings'] : array();
			}
		}
		$isOn = function ( $key ) use ( $saved ) {
			return isset( $saved[ $key ] ) && '1' === (string) $saved[ $key ];
		};

		$filterSettings['display_status_private'] = $isOn( 'display_status_private' );
		$filterSettings['remove_actions']         = $isOn( 'remove_actions' );
		$this->savedHasSort                       = ! empty( $saved['filters']['order'] ) && is_string( $saved['filters']['order'] ) && false !== strpos( $saved['filters']['order'], '"wpfSortBy"' );

		unset( $filterSettings['default_query'], $filterSettings['default_query_raw'], $filterSettings['default_query_sig'] );
		$raw = isset( $_POST['wpf_dq'] ) ? (string) wp_unslash( $_POST['wpf_dq'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified against the HMAC below, then JSON-decoded.
		$sig = isset( $_POST['wpf_dq_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['wpf_dq_sig'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the caller.
		if ( '' !== $raw && '' !== $sig && $isOn( 'third_party_prefilter' ) && hash_equals( WooBeWoo_PF_Woofilters::defaultQuerySig( $filterId, $raw ), $sig ) ) {
			$defaultQuery = json_decode( $raw, true );
			if ( is_array( $defaultQuery ) ) {
				$filterSettings['default_query'] = $defaultQuery;
			}
		}

		$this->savedPerPage = isset( $saved['count_product_shop'] ) ? (int) $saved['count_product_shop'] : 0;
		if ( ! empty( $saved['filters']['order'] ) && is_string( $saved['filters']['order'] ) && preg_match_all( '/"f_per_page_list"\s*:\s*"([^"]*)"/', $saved['filters']['order'], $m ) ) {
			foreach ( $m[1] as $list ) {
				foreach ( explode( ',', $list ) as $n ) {
					$this->savedPerPage = max( $this->savedPerPage, (int) $n );
				}
			}
		}
		return $filterSettings;
	}

	/**
	 * 4.0.1: a page size from the request is kept within what the shop and the saved filter allow.
	 *
	 * @since 4.0.1
	 */
	private function safePerPage( $value ) {
		$value   = (int) $value;
		$default = function_exists( 'wc_get_default_products_per_row' ) ? (int) apply_filters( 'loop_shop_per_page', wc_get_default_products_per_row() * wc_get_default_product_rows_per_page() ) : (int) get_option( 'posts_per_page', 12 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
		if ( -1 === $value ) {
			return -1 === $default ? -1 : max( 1, $default );
		}
		if ( $value < 1 ) {
			return $default > 0 ? $default : 12;
		}
		return min( $value, max( 100, $default, (int) $this->savedPerPage ) );
	}

	public function createArgsForFilteringBySettings( $filtersDataBackend, $queryvars, $filterSettings, $generalSettings, $woocommerceSettings, $shortcodeAttr ) {
		$queryvars['product_tag']   = isset( $queryvars['product_tag'] ) ? $queryvars['product_tag'] : false;
		$queryvars['product_brand'] = isset( $queryvars['product_brand'] ) ? $queryvars['product_brand'] : false;
		$queryvars['pwb-brand']     = isset( $queryvars['pwb-brand'] ) ? $queryvars['pwb-brand'] : false;
		$queryvars['tax_page']      = isset( $queryvars['tax_page'] ) ? $queryvars['tax_page'] : false;
		$queryvars['vendors']       = isset( $queryvars['vendors'] ) ? $queryvars['vendors'] : false;
		$asDefaultCats              = array();
		$settingIds                 = array_column( $filtersDataBackend, 'id' );
		$settingCats                = array_keys( $settingIds, 'wpfCategory' );
		$MultiLogic                 = isset( $filterSettings['f_multi_logic'] ) ? $filterSettings['f_multi_logic'] : 'and';
		if ( ! count( $settingCats ) ) {
			foreach ( $generalSettings as $generalSingle ) {
				if ( ( 'wpfCategory' == $generalSingle['id'] ) && $generalSingle['settings']['f_filtered_by_selected'] && ! empty( $generalSingle['settings']['f_mlist[]'] ) ) {
					$asDefaultCats = array_merge( $asDefaultCats, explode( ',', $generalSingle['settings']['f_mlist[]'] ) );
					break;
				}
			}
		}
		$module = $this->getModule();

		$postStatus = ( isset( $filterSettings['display_status_private'] ) && $filterSettings['display_status_private'] )
			? array( 'publish', 'private' )
			: 'publish';

		$args = array(
			'post_type'           => 'product',
			'post_status'         => $postStatus,
			'paged'               => 1,
			'posts_per_page'      => $queryvars['posts_per_page'],
			'ignore_sticky_posts' => true,
			'wpf_query'           => 1,
			'tax_query'           => array( 'wpf_tax' => 1 ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		);
		if (
			! empty( $filterSettings['default_query'] ) &&
			is_array( $filterSettings['default_query'] )
		) {
			// Only allow supported query arguments from third-party product grids.
			$allowedQueryArgs = array(
				'tax_query',
				'meta_query',
				'orderby',
				'order',
				'meta_key',
				'meta_value',
				'meta_type',
				'author',
				'author_name',
				'author__in',
				'post__in',
				'post__not_in',
				'product_cat',
				'product_tag',
				'product_brand',
				'pwb-brand',
				's',
				'date_query',
				'year',
				'monthnum',
				'day',
			);

			$defaultQuery = array_intersect_key(
				$filterSettings['default_query'],
				array_flip( $allowedQueryArgs )
			);

			// Merge only approved query arguments.
			$args = array_merge( $args, $defaultQuery );

			// Preserve the allowed WooCommerce post types.
			if ( isset( $filterSettings['default_query']['post_type'] ) ) {
				$requestedPostTypes = array_filter(
					(array) $filterSettings['default_query']['post_type']
				);

				if (
					! array_diff(
						$requestedPostTypes,
						array( 'product', 'product_variation' )
					)
				) {
					$args['post_type'] = $requestedPostTypes;
				}
			}

			// Enforce trusted query restrictions.
			$args['post_status']    = $postStatus;
			$args['posts_per_page'] = $queryvars['posts_per_page'];
			$args['paged']          = 1;

			unset(
				$args['nopaging'],
				$args['posts_per_archive_page'],
				$args['showposts'],
				$args['offset'],
				$args['perm'],
				$args['post_password'],
				$args['has_password']
			);
		}

		$args['tax_query'] = $module->addHiddenFilterQuery( $args['tax_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query

		$isAllProductsFiltering = ! empty( $filterSettings['all_products_filtering'] ) && $filtersDataBackend;

		$hasCategoryFilter = false;
		foreach ( $filtersDataBackend as $filteringSettings ) {
			if (
				'wpfCategory' === $filteringSettings['id'] &&
				! empty( $filteringSettings['settings'] )
			) {
				$hasCategoryFilter = true;
				break;
			}
		}

		if ( ! $isAllProductsFiltering ) {
			if (
				! $hasCategoryFilter &&
				(
					isset( $queryvars['product_category_id'] ) ||
					$asDefaultCats
				) &&
				! $queryvars['product_tag'] &&
				! $queryvars['product_brand'] &&
				! $queryvars['pwb-brand']
			) {
				$args['tax_query'][] = array(
					'taxonomy'         => 'product_cat',
					'field'            => 'id',
					'terms'            => isset( $queryvars['product_category_id'] ) ? $queryvars['product_category_id'] : $asDefaultCats,
					'include_children' => true,
				);
			} elseif ( $queryvars['product_tag'] ) {
				$args['tax_query'][] = array(
					'taxonomy'         => 'product_tag',
					'field'            => 'id',
					'terms'            => $queryvars['product_tag'],
					'include_children' => true,
				);
			} elseif ( $queryvars['product_brand'] ) {
				$args['tax_query'][] = array(
					'taxonomy'         => 'product_brand',
					'field'            => 'id',
					'terms'            => $queryvars['product_brand'],
					'include_children' => true,
				);
			} elseif ( $queryvars['pwb-brand'] ) {
				$args['tax_query'][] = array(
					'taxonomy'         => 'pwb-brand',
					'field'            => 'id',
					'terms'            => $queryvars['pwb-brand'],
					'include_children' => true,
				);
			} elseif ( $queryvars['vendors'] ) {
				if ( is_numeric( $queryvars['vendors'] ) ) {
					$args['author'] = $queryvars['vendors'];
				} else {
					$args['author_name'] = $queryvars['vendors'];
				}
			} elseif ( is_array( $queryvars['tax_page'] ) && isset( $queryvars['tax_page']['taxonomy'], $queryvars['tax_page']['term'] ) && self::shopperTaxonomy( $queryvars['tax_page']['taxonomy'], true ) && is_scalar( $queryvars['tax_page']['term'] ) ) {
				// 4.2.0: only a product taxonomy shoppers can see, and a term id (before: any registered taxonomy,
				// so the products of a private one could be listed).
				$args['tax_query'][] = array(
					'taxonomy'         => $queryvars['tax_page']['taxonomy'],
					'field'            => 'id',
					'terms'            => (int) $queryvars['tax_page']['term'],
					'include_children' => true,
				);
			}
		}

		if ( $shortcodeAttr ) {
			// first adds parameters from the shortcode
			new WC_Shortcode_Products( $shortcodeAttr );
		}

		// set woocommerce sorting data if we do not have own sorting filtering
		$isWpfSortBy = array_search( 'wpfSortBy', array_column( $filtersDataBackend, 'id' ) );
		if ( ! $isWpfSortBy && isset( $woocommerceSettings['woocommercefSortBy'] ) ) {
			$filtersDataBackend[] = array(
				'id'       => 'wpfSortBy',
				'settings' => $woocommerceSettings['woocommercefSortBy'],
			);
		}

		$temp = array();
		foreach ( $filtersDataBackend as $setting ) {
			if ( ! empty( $setting['settings'] ) ) {
				$metaQuery = WooBeWoo_PF_Dispatcher::applyFilters( 'addAjaxCustomMetaQueryPro', array(), $setting, $filterSettings );
				if ( ! empty( $metaQuery ) ) {
					$args['meta_query'][] = $metaQuery;
					continue;
				}

				switch ( $setting['id'] ) {
					case 'wpfPrice':
						$priceStr = $setting['settings'][0];
						$priceVal = explode( ',', $priceStr );

						if ( $priceVal[0] >= 0 && $priceVal[1] >= 0 ) {
							$temp['wpfPrice']['wpf_min_price'] = $priceVal[0];
							$temp['wpfPrice']['wpf_max_price'] = $priceVal[1];
						}
						break;
					case 'wpfPriceRange':
						$priceStr = $setting['settings'][0];
						$priceVal = explode( ',', $priceStr );
						if ( count( $priceVal ) == 2 && ( false !== $priceVal[0] ) ) {
							$temp['wpfPrice']['wpf_min_price'] = ( '' == $priceVal[0] ? null : $priceVal[0] );
							$temp['wpfPrice']['wpf_max_price'] = ( '' == $priceVal[1] ? null : $priceVal[1] );
						}
						break;
					case 'wpfSortBy':
						$sortBy = ( is_array( $setting['settings'] ) ) ? $setting['settings'][0] : $setting['settings'];
						// 4.0.1: other plugins' query clauses are dropped for the sort only when the saved filter has a Sort
						// block or the sort came from WooCommerce's own dropdown, not for any request naming a sort.
						if ( null === $this->savedHasSort || $this->savedHasSort || ! empty( $woocommerceSettings['woocommercefSortBy'] ) ) {
							remove_all_filters( 'posts_clauses' );
						}
						switch ( $sortBy ) {
							case 'title':
								$args['orderby'] = 'title';
								$args['order']   = 'ASC';
								break;
							case 'title-desc':
								$args['orderby'] = 'title';
								$args['order']   = 'DESC';
								break;
							case 'rand':
								$args['orderby'] = 'rand';
								break;
							case 'date':
								$args['orderby'] = array(
									'date' => 'DESC',
									'ID'   => 'ASC',
								);
								$args['order']   = 'DESC';
								break;
							case 'date-asc':
								$args['orderby'] = array(
									'date' => 'ASC',
									'ID'   => 'ASC',
								);
								$args['order']   = 'ASC';
								break;
							case 'price':
								$args['orderby']  = 'meta_value_num';
								$args['order']    = 'ASC';
								$args['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
								break;
							case 'price-desc':
								$args['orderby']  = 'meta_value_num';
								$args['order']    = 'DESC';
								$args['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
								break;
							case 'popularity':
								$args['orderby']  = 'meta_value_num';
								$args['order']    = 'DESC';
								$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
								break;
							case 'rating':
								$args['meta_key'] = '_wc_average_rating'; // @codingStandardsIgnoreLine
								$args['orderby']  = array(
									'meta_value_num' => 'DESC',
									'ID'             => 'ASC',
								);
								break;
							case 'sku':
								add_filter( 'posts_clauses', array( WooBeWoo_PF_Frame::_()->getModule( 'woofilters' ), 'addSKUOrder' ) );
								break;
							case 'sku-desc':
								add_filter( 'posts_clauses', array( WooBeWoo_PF_Frame::_()->getModule( 'woofilters' ), 'addSKUOrderDesc' ) );
								break;
						}
						break;
					case 'wpfCategory':
						$categoryIds           = $setting['settings'];
						$logic                 = isset( $setting['logic'] ) ? $setting['logic'] : 'and';
						$temp['wpfCategory'][] = array(
							'taxonomy'         => 'product_cat',
							'field'            => 'term_id',
							'terms'            => $categoryIds,
							'operator'         => 'not' == $logic ? 'NOT IN' : ( 'or' == $logic || count( $categoryIds ) <= 1 ? 'IN' : 'AND' ),
							'include_children' => ( isset( $setting['children'] ) && ( '1' == $setting['children'] ) ),
						);
						break;
					case 'wpfPerfectBrand':
						$brandIds            = $setting['settings'];
						$logic               = isset( $setting['logic'] ) ? $setting['logic'] : 'and';
						$args['tax_query'][] = array(
							'taxonomy'         => 'pwb-brand',
							'field'            => 'term_id',
							'terms'            => $brandIds,
							'operator'         => 'not' == $logic ? 'NOT IN' : ( 'or' == $logic || count( $brandIds ) <= 1 ? 'IN' : 'AND' ),
							'include_children' => ( isset( $setting['children'] ) && ( '1' == $setting['children'] ) ),
						);
						break;
					case 'wpfTags':
						$tagsIdStr = $setting['settings'];
						if ( $tagsIdStr ) {
							$logic             = isset( $setting['logic'] ) ? $setting['logic'] : 'and';
							$temp['wpfTags'][] = array(
								'taxonomy' => 'product_tag',
								'field'    => 'id',
								'terms'    => $tagsIdStr,
								'operator' => 'not' == $logic ? 'NOT IN' : ( 'or' == $logic || count( $tagsIdStr ) <= 1 ? 'IN' : 'AND' ),
							);
						}
						break;
					case 'wpfAttribute':
						$attrIds        = $setting['settings'];
						$customPrefixes = WooBeWoo_PF_Dispatcher::applyFilters( 'getCustomPrefixes', array(), false );
						$pos            = strpos( $setting['name'], '-' );
						if ( ! $pos || ! in_array( substr( $setting['name'], 0, $pos + 1 ), $customPrefixes ) ) {
							$taxonomy = '';
							foreach ( $attrIds as $attr ) {
								$term = is_scalar( $attr ) ? get_term( (int) $attr ) : null;
								if ( $term && ! is_wp_error( $term ) && $term->taxonomy && self::shopperTaxonomy( $term->taxonomy ) ) { // 4.2.0: see shopperTaxonomy()
									$taxonomy = $term->taxonomy;
									break;
								}
							}
							if ( '' !== $taxonomy ) {
								$logic                  = isset( $setting['logic'] ) ? $setting['logic'] : 'and';
								$logics                 = $module->getAttrFilterLogic( 'loop' );
								$operator               = array_key_exists( $logic, $logics ) ? $logics[ $logic ] : ( 'not' == $logic ? 'NOT IN' : 'IN' );
								$temp['wpfAttribute'][] = array(
									'taxonomy' => $taxonomy,
									'field'    => 'id',
									'terms'    => $attrIds,
									'operator' => $operator,
								);
							}
						}
						break;
					case 'wpfAuthor':
						if ( isset( $setting['settings'][0] ) && '' !== $setting['settings'][0] ) {
							$args['author__in'] = $setting['settings'];
						}
						break;
					case 'wpfFeatured':
						$enable = $setting['settings'][0];
						if ( '1' === $enable ) {
							$args['tax_query'][] = array(
								'taxonomy' => 'product_visibility',
								'field'    => 'name',
								'terms'    => 'featured',
								'operator' => 'IN',
							);
						}
						break;
					case 'wpfOnSale':
						$enable = $setting['settings'][0];
						if ( '1' === $enable ) {
							$args['post__in'] = array_merge( array( 0 ), wc_get_product_ids_on_sale() );
						}
						break;
					case 'wpfInStock':
						$stockstatus = $setting['settings'];
						if ( $stockstatus ) {
							$metaKeyId = $module->getMetaKeyId( '_stock_status' );
							if ( $metaKeyId ) {
								$stockValues = WooBeWoo_PF_Frame::_()->getModule( 'meta' )->getModel( 'meta_values' )->getKeyValueIds( $metaKeyId, array(), true );
								if ( ! is_array( $stockstatus ) ) {
									$stockstatus = array( $stockstatus );
								}
								$values = array();
								foreach ( $stockstatus as $ss ) {
									$foundId = array_search( $ss, $stockValues );
									if ( false !== $foundId ) {
										$values[] = $foundId;
									}
								}
								$module->addWpfMetaClauses(
									array(
										'keyId'    => $metaKeyId,
										'isAnd'    => false,
										'values'   => $values,
										'field'    => 'id',
										'urlParam' => $setting['name'],
									)
								);
							} else {
								$metaQuery = array(
									'key'     => '_stock_status',
									'value'   => $stockstatus,
									'compare' => 'IN',
								);
							}
							$args['meta_query'][] = $metaQuery;
						}
						break;
					case 'wpfRating':
						$ratingRange = $setting['settings'];
						if ( is_array( $ratingRange ) ) {
							foreach ( $ratingRange as $range ) {
								$range = strpos( $range, '-' ) !== false ? explode( '-', $range ) : array( intval( $range ) );
								break;
							}
							if ( isset( $range[1] ) && intval( $range[1] ) !== 5 ) {
								$range[1] = $range[1] - 0.001;
							}
							if ( $range[0] ) {
								$isBetween = isset( $range[1] ) && $range[1];
								$metaKeyId = $module->getMetaKeyId( '_wc_average_rating' );
								if ( $metaKeyId ) {
									$module->addWpfMetaClauses(
										array(
											'keyId'    => $metaKeyId,
											'isAnd'    => ( $isBetween ? 'BETWEEN' : false ),
											'values'   => $range,
											'field'    => 'int',
											'urlParam' => $setting['name'],
										)
									);
								} elseif ( $isBetween ) {
										$metaQuery            = array(
											'key'     => '_wc_average_rating',
											'value'   => array( $range[0], $range[1] ),
											'type'    => 'DECIMAL',
											'compare' => 'BETWEEN',
										);
										$args['meta_query'][] = $metaQuery;
								} else {
									$metaQuery            = array(
										'key'     => '_wc_average_rating',
										'value'   => $range[0],
										'type'    => 'DECIMAL',
										'compare' => '=',
									);
									$args['meta_query'][] = $metaQuery;
								}
							}
						}
						break;
					case 'wpfCustomField':
						$customfield = $setting['settings'] ?? array();
						$name        = $setting['name'] ?? '';
						$meta_key    = substr( $name, 3 );

						if ( empty( $meta_key ) || empty( $customfield ) ) {
							break;
						}

						$customOptions = WooBeWoo_PF_Frame::_()
							->getModule( 'woofilters' )
							->getModel( 'woofilters' )
							->getCustomFieldFilterOptions( 'product' );

						// 4.0.1: only the ACF product fields the custom field filter offers.
						if ( ! isset( $customOptions[ $meta_key ] ) ) {
							break;
						}
						// 4.2.0: and only the choices that field defines (the ones the filter lists). Before, any text was
						// searched with LIKE, so a visitor could test a field's content one piece at a time.
						$customfield = WooBeWoo_PF_Woofilters::onlyFieldChoices( $customfield, $customOptions[ $meta_key ] );

						$fieldtype = $customOptions[ $meta_key ]['type'] ?? '';

						if ( ! is_array( $customfield ) ) {
							$customfield = strpos( $customfield, '|' ) !== false
								? explode( '|', $customfield )
								: array( $customfield );
						}

						$values = array_filter( array_map( 'trim', $customfield ) );
						if ( empty( $values ) ) {
							break;
						}

						$clauses = array();
						foreach ( $values as $single_value ) {
							$normalized = trim( $single_value );

							// Checkbox values are commonly stored serialized.
							$search = ( 'checkbox' === $fieldtype )
								? '"' . $normalized . '"'
								: $normalized;

							$clauses[] = array(
								'key'     => $meta_key,
								'value'   => $search,
								'compare' => 'LIKE',
							);
						}

						if ( ! empty( $clauses ) ) {
							if ( count( $clauses ) === 1 ) {
								$args['meta_query'][] = $clauses[0];
							} else {
								$clauses['relation']  = 'OR';
								$args['meta_query'][] = $clauses;
							}
						}
						break;
					case 'wpfBrand':
						$brandsIdStr = $setting['settings'];
						if ( $brandsIdStr ) {
							$args['tax_query'][] = array(
								'taxonomy' => 'product_brand',
								'field'    => 'id',
								'terms'    => $brandsIdStr,
								'operator' => ( isset( $setting['logic'] ) && ( 'or' == $setting['logic'] ) ? 'IN' : 'AND' ),
							);
						}
						break;
					case 'wpfVendors':
						$vendorIds = $setting['settings'];
						if ( ! empty( $vendorIds ) ) {
							$args['author__in'] = $vendorIds;
						}
						break;
					case 'wpfSearchNumber':
						if ( ! empty( $setting['settings']['value'] ) ) {
							$args['tax_query'] = WooBeWoo_PF_Dispatcher::applyFilters( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
								'addCustomTaxQueryPro',
								$args['tax_query'],
								array( $setting['name'] => $setting['settings']['value'] ),
								'url'
							);
						}
						break;
				}
			}
		}
		// WooBeWoo_PF_Dispatcher::doAction('addArgsForFilteringBySettings', $filtersDataBackend);

		if ( isset( $temp['wpfCategory'] ) ) {
			$temp['wpfCategory']['relation'] = strtoupper( $MultiLogic );
			$args['tax_query'][]             = $temp['wpfCategory'];
		}
		if ( isset( $temp['wpfAttribute'] ) ) {
			$temp['wpfAttribute']['relation'] = strtoupper( $MultiLogic );
			$args['tax_query'][]              = $temp['wpfAttribute'];
		}
		if ( isset( $temp['wpfTags'] ) ) {
			$temp['wpfTags']['relation'] = strtoupper( $MultiLogic );
			$args['tax_query'][]         = $temp['wpfTags'];
		}
		if ( isset( $args['tax_query'] ) && ! empty( $args['tax_query'] ) ) {
			$args['tax_query']['relation'] = 'AND';
		}
		if ( isset( $temp['wpfPrice'] ) ) {
			$args['meta_query'][] = $module->preparePriceFilter( $temp['wpfPrice']['wpf_min_price'], $temp['wpfPrice']['wpf_max_price'] );
		}
		$sortByTitle = ! empty( $filterSettings['sort_by_title'] ) ? $filterSettings['sort_by_title'] : false;
		if ( $sortByTitle ) {
			$args = $module->addCustomOrder( $args, 'title' );
		}
		if ( empty( $args['orderby'] ) ) {
			$WC_Query = new WC_Query();

			$args['orderby'] = 'menu_order title';
			$args['order']   = 'ASC';
			if ( $shortcodeAttr ) {
				if ( isset( $shortcodeAttr['orderby'] ) && '' !== $shortcodeAttr['orderby'] ) {
					$args['orderby'] = ( 'price-desc' === $shortcodeAttr['orderby'] ) ? 'price' : $shortcodeAttr['orderby'];
				}
				if ( isset( $shortcodeAttr['order'] ) && '' !== $shortcodeAttr['order'] ) {
					$args['order'] = ( isset( $shortcodeAttr['orderby'] ) && 'price-desc' === $shortcodeAttr['orderby'] )
						? 'DESC'
						: $shortcodeAttr['order'];
				}
			} else {
				$vars = $WC_Query->get_catalog_ordering_args();
				if ( is_array( $vars ) && ! empty( $vars['orderby'] ) ) {
					$args['orderby'] = $vars['orderby'];
					$args['order']   = empty( $vars['order'] ) ? 'ASC' : $vars['order'];
					if ( ! empty( $vars['meta_key'] ) ) {
						$args['meta_key'] = $vars['meta_key']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					}
				}
			}
		}
		$args = $module->addWooOptions( $args );

		if ( $shortcodeAttr ) {
			if ( ! isset( $filterSettings['do_not_use_shortcut'] ) || ! $filterSettings['do_not_use_shortcut'] ) {
				$args = $this->addShortcodeAttrToArgs( $args, $shortcodeAttr, $filterSettings );
			}
		}
		return $args;
	}

	/**
	 * Add shortcode adttributes to wp_query filtering args
	 *
	 * @param array $args
	 * @param array $shortcodeAttr
	 * @param array $filterSettings
	 *
	 * @return void
	 */
	public function addShortcodeAttrToArgs( $args, $shortcodeAttr, $filterSettings ) {
		if ( ! empty( $shortcodeAttr['rows'] && ! empty( $shortcodeAttr['columns'] ) ) ) {
			$shortcodeAttr['limit'] = $shortcodeAttr['columns'] * $shortcodeAttr['rows'];
			$args['posts_per_page'] = intval( $shortcodeAttr['limit'] );
		}

		$args = $this->setCategoriesQueryArgs( $args, $shortcodeAttr );
		$args = $this->setTagsQueryArgs( $args, $shortcodeAttr );
		$args = $this->setAttributesQueryArgs( $args, $shortcodeAttr );

		return $args;
	}

	public function setCategoriesQueryArgs( $args, $shortcodeAttr ) {
		if ( ! empty( $shortcodeAttr['category'] ) ) {
			$categories = array_map( 'sanitize_title', explode( ',', $shortcodeAttr['category'] ) );
			$field      = 'slug';

			if ( is_numeric( $categories[0] ) ) {
				$field      = 'term_id';
				$categories = array_map( 'absint', $categories );
				// Check numeric slugs.
				foreach ( $categories as $cat ) {
					$the_cat = get_term_by( 'slug', $cat, 'product_cat' );
					if ( false !== $the_cat ) {
						$categories[] = $the_cat->term_id;
					}
				}
			}

			$args['tax_query'][] = array(
				'taxonomy'         => 'product_cat',
				'terms'            => $categories,
				'field'            => $field,
				'operator'         => $shortcodeAttr['cat_operator'],

				/*
				 * When cat_operator is AND, the children categories should be excluded,
				 * as only products belonging to all the children categories would be selected.
				 */
				'include_children' => 'AND' === $shortcodeAttr['cat_operator'] ? false : true,
			);
		}

		return $args;
	}

	public function setTagsQueryArgs( $args, $shortcodeAttr ) {
		if ( ! empty( $shortcodeAttr['tag'] ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_tag',
				'terms'    => array_map( 'sanitize_title', explode( ',', $shortcodeAttr['tag'] ) ),
				'field'    => 'slug',
				'operator' => $shortcodeAttr['tag_operator'],
			);
		}

		return $args;
	}

	public function setAttributesQueryArgs( $args, $shortcodeAttr ) {
		if ( ! empty( $shortcodeAttr['attribute'] ) || ! empty( $shortcodeAttr['terms'] ) ) {
			$taxonomy = strstr( $shortcodeAttr['attribute'], 'pa_' ) ? sanitize_title( $shortcodeAttr['attribute'] ) : 'pa_' . sanitize_title( $shortcodeAttr['attribute'] );
			$terms    = $shortcodeAttr['terms'] ? array_map( 'sanitize_title', explode( ',', $shortcodeAttr['terms'] ) ) : array();
			$field    = 'slug';

			if ( $terms && is_numeric( $terms[0] ) ) {
				$field = 'term_id';
				$terms = array_map( 'absint', $terms );
				// Check numeric slugs.
				foreach ( $terms as $term ) {
					$theTerm = get_term_by( 'slug', $term, $taxonomy );
					if ( false !== $theTerm ) {
						$terms[] = $theTerm->term_id;
					}
				}
			}

			// If no terms were specified get all products that are in the attribute taxonomy.
			if ( ! $terms ) {
				$terms = get_terms(
					array(
						'taxonomy' => $taxonomy,
						'fields'   => 'ids',
					)
				);
				$field = 'term_id';
			}

			// We always need to search based on the slug as well, this is to accommodate numeric slugs.
			$args['tax_query'][] = array(
				'taxonomy' => $taxonomy,
				'terms'    => $terms,
				'field'    => $field,
				'operator' => $shortcodeAttr['terms_operator'],
			);
		}

		return $args;
	}

	/**
	 * getPermissions.
	 *
	 * @version 3.3.0
	 * @since   3.1.3
	 *
	 * @return array
	 */
	public function getPermissions() {
		return array(
			WPF_METHODS => array(
				'woobewoo_pf_get_list_for_table'  => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_save'                => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_remove_group'        => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_delete_by_id'        => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_toggle_filter'       => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_save_category_label' => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_draw_filter_ajax'    => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_get_taxonomy_terms'  => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_builder_terms'       => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_filters_frontend'    => array(
					WPF_GUEST,
					WPF_ADMIN,
					WPF_LOGGED,
				),
				'woobewoo_pf_versions_list'       => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_versions_restore'    => array(
					WPF_ADMIN,
				),
				'woobewoo_pf_export_filters'      => array(
					WPF_ADMIN,
				),
			),
		);
	}
}
