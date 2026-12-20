<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Woofilters_Model Class
 *
 * @version 4.1.3
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Woofilters_Model extends WooBeWoo_PF_Model {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->_setTbl( 'filters' );
	}

	/**
	 * getAllFilters.
	 *
	 * @version 3.4.0
	 */
	public function getAllFilters() {
		$filterTypes = array(
			'wpfPrice'        => array(
				'name'         => esc_html__( 'Price', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'price', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
				'group'        => 'wpfPriceRange',
			),
			'wpfPriceRange'   => array(
				'name'         => esc_html__( 'Price range', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'price range', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
				'group'        => 'wpfPrice',
			),
			'wpfSortBy'       => array(
				'name'         => esc_html__( 'Sort by', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'sort by', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
			),
			'wpfCategory'     => array(
				'name'         => esc_html__( 'Product categories', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'category', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => false,
				'content_type' => 'taxonomy',
				'filtername'   => 'wpf_filter_cat',
			),
			'wpfTags'         => array(
				'name'         => esc_html__( 'Product tags', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'tag', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => false,
				'content_type' => 'taxonomy',
				'filtername'   => 'product_tag',
			),
			'wpfAttribute'    => array(
				'name'         => esc_html__( 'Attribute', 'woo-product-filter' ),
				'slug'         => '',
				'enabled'      => true,
				'unique'       => false,
				'content_type' => 'taxonomy',
			),
			'wpfAuthor'       => array(
				'name'         => esc_html__( 'Author', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'author', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'user',
			),
			'wpfFeatured'     => array(
				'name'         => esc_html__( 'Featured', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'featured', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
			),
			'wpfOnSale'       => array(
				'name'         => esc_html__( 'On sale', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'on sale', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
			),
			'wpfInStock'      => array(
				'name'         => esc_html__( 'Stock status', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'stock status', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
			),
			'wpfRating'       => array(
				'name'         => esc_html__( 'Rating', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'rating', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
			),
			'wpfSearchText'   => array(
				'name'         => esc_html__( 'Search by Text', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'text', 'woo-product-filter' ),
				'enabled'      => false,
				'unique'       => true,
				'content_type' => '',
			),
			'wpfSearchNumber' => array(
				'name'         => esc_html__( 'Search by Number', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'number', 'woo-product-filter' ),
				'enabled'      => false,
				'unique'       => false,
				'content_type' => '',
			),
			'wpfCustomField'  => array(
				'name'         => esc_html__( 'Custom Field (Allow ACF plugin)', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'custom_field', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => true,
				'content_type' => 'meta',
			),
		);

		/**
		 * Plugin compatibility.
		 *
		 * @link https://wordpress.org/plugins/perfect-woocommerce-brands
		 */
		if ( taxonomy_exists( 'pwb-brand' ) ) {
			$filterTypes['wpfPerfectBrand'] = array(
				'name'         => esc_html__( 'Perfect brands', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'brand', 'woo-product-filter' ),
				'enabled'      => true,
				'unique'       => false,
				'content_type' => 'taxonomy',
			);
		}

		/**
		 * Plugin compatibility and native WC `product_brand` taxonomy.
		 *
		 * @version 2.9.7
		 *
		 * @link https://woocommerce.com/products/brands
		 */
		if ( taxonomy_exists( 'product_brand' ) ) {
			$filterTypes['wpfBrand'] = array(
				'name'         => esc_html__( 'Product brands', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'brand', 'woo-product-filter' ),
				'enabled'      => false,
				'unique'       => true,
				'content_type' => 'taxonomy',
				'filtername'   => 'product_brand',
			);
		}

		/**
		 * Plugin compatibility.
		 *
		 * @link https://wordpress.org/plugins/wc-vendors/
		 */
		if ( class_exists( 'WC_Vendors' ) ) {
			$filterTypes['wpfVendors'] = array(
				'name'         => esc_html__( 'Vendors', 'woo-product-filter' ),
				'slug'         => esc_attr__( 'vendors', 'woo-product-filter' ),
				'enabled'      => false,
				'unique'       => true,
				'content_type' => 'user',
			);
		}

		/**
		 * Blocks registered with WooBeWoo_PF_Blocks (4.0.0): name, slug, enabled (a Pro block only with Pro), unique,
		 * content_type. A built-in id is never overwritten.
		 */
		if ( class_exists( 'WooBeWoo_PF_Blocks' ) ) {
			foreach ( WooBeWoo_PF_Blocks::all() as $id => $def ) {
				if ( ! isset( $filterTypes[ $id ] ) ) {
					$filterTypes[ $id ] = WooBeWoo_PF_Blocks::filter_type( $def );
				}
			}
		}

		return WooBeWoo_PF_Dispatcher::applyFilters( 'addFilterTypes', $filterTypes );
	}

	/**
	 * Function to get ACF custom fields or empty array if ACF is not installed.
	 *
	 * @version 3.1.7
	 * @since   3.1.7
	 */
	public function getCustomFieldFilterOptions( $post_type ) {
		// Check if ACF is installed
		if ( class_exists( 'ACF' ) ) {
			$result = array();
			// 1. Get all field groups assigned to this post type
			$field_groups = acf_get_field_groups( array( 'post_type' => $post_type ) );
			if ( ! $field_groups ) {
				return $result; // No groups → empty
			}
			foreach ( $field_groups as $group ) {
				// 2. Get all fields in this group
				$fields = acf_get_fields( $group['key'] ); // or $group['ID']

				if ( ! $fields ) {
					continue;
				}
				foreach ( $fields as $field ) {
					// Skip if no name (rare, but safety)
					if ( empty( $field['name'] ) || ! in_array( $field['type'], array( 'radio', 'checkbox' ) ) ) {
						continue;
					}
					$field_values = isset( $field['choices'] ) ? $field['choices'] : array();
					if ( $field['type'] === 'radio' ) {
						// If it's a radio field, we'll store the value(s) as an array
						$result[ $field['name'] ] = array(
							'value' => array_keys( $field_values ), // Returns selected values as an array
							'type'  => 'radio',
							'name'  => $field['name'],
							'label' => $field['label'], // Using the first label as the label
						);
					}
					// For checkbox fields, we'll store the selected values as an array
					if ( $field['type'] === 'checkbox' ) {
						// For checkbox fields, we store all selected values and their labels
						$result[ $field['name'] ] = array(
							'value' => array_keys( $field_values ), // Collect all selected checkbox values as an array
							'type'  => 'checkbox',
							'name'  => $field['name'],
							'label' => $field['label'], // Using the first checkbox label for simplicity
						);
					}
				}
			}
			return $result;
		}
		return array(); // If ACF is not installed, return an empty array
	}

	/**
	 * getSortByFilterLabels.
	 */
	public function getSortByFilterLabels( $params = array() ) {
		$labels = $this->getFilterLabels( 'SortBy' );

		if ( $params ) {
			$newLabels = array();
			$field     = 'f_options[]';

			foreach ( $params as $key => $value ) {
				if ( 'wpfSortBy' == $value->id && isset( $value->settings ) && ! empty( $value->settings->{$field} ) ) {
					foreach ( explode( ',', $value->settings->{$field} ) as $_key => $_value ) {
						if ( isset( $labels[ $_value ] ) ) {
							$newLabels[ $_value ] = $labels[ $_value ];
						}
					}
					break;
				}
			}

			if ( $newLabels ) {
				if ( count( $newLabels ) != count( $labels ) ) {
					$diff = array_diff( $labels, $newLabels );
					if ( $diff ) {
						$newLabels = array_merge( $newLabels, $diff );
					}
				}
				return $newLabels;
			}
		}

		return $labels;
	}

	/**
	 * getFilterLabels.
	 */
	public function getFilterLabels( $filter ) {
		switch ( $filter ) {
			case 'SortBy':
				$labels = array(
					'default'    => esc_html__( 'Default', 'woo-product-filter' ),
					'popularity' => esc_html__( 'Popularity', 'woo-product-filter' ),
					'rating'     => esc_html__( 'Rating', 'woo-product-filter' ),
					'date'       => esc_html__( 'Newness', 'woo-product-filter' ),
					'date-asc'   => esc_html__( 'Oldest first', 'woo-product-filter' ),
					'price'      => esc_html__( 'Price: low to high', 'woo-product-filter' ),
					'price-desc' => esc_html__( 'Price: high to low', 'woo-product-filter' ),
					'rand'       => esc_html__( 'Random', 'woo-product-filter' ),
					'title'      => esc_html__( 'Name A to Z', 'woo-product-filter' ),
					'title-desc' => esc_html__( 'Name Z to A', 'woo-product-filter' ),
					'sku'        => esc_html__( 'SKU ascending', 'woo-product-filter' ),
					'sku-desc'   => esc_html__( 'SKU descending', 'woo-product-filter' ),
				);
				$custom = apply_filters( 'woocommerce_catalog_orderby', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				if ( ! empty( $custom ) ) {
					$labels = array_merge( $labels, $custom );
				}
				break;
			case 'InStock':
				$labels = array(
					'instock'     => esc_html__( 'In Stock', 'woo-product-filter' ),
					'outofstock'  => esc_html__( 'Out of Stock', 'woo-product-filter' ),
					'onbackorder' => esc_html__( 'On Backorder', 'woo-product-filter' ),
				);
				break;
			case 'OnSale':
				$labels = array(
					'onsale' => esc_html__( 'On Sale', 'woo-product-filter' ),
				);
				break;
			case 'Category':
			case 'PerfectBrand':
			case 'Tags':
			case 'Attribute':
			case 'Author':
				$labels = array(
					'search' => esc_html__( 'Search ...', 'woo-product-filter' ),
				);
				break;
			default:
				$labels = array();
				break;
		}
		return $labels;
	}

	/**
	 * syncSlugFormatRewriteSiteOption.
	 *
	 * @version 3.3.0
	 * @since   3.1.7
	 */
	public function syncSlugFormatRewriteSiteOption() {
		$enabled = 0;
		$prev    = (int) get_option( 'wpf_slug_format_rewrite_active', 0 );
		$rows    = $this->setSelectFields( 'setting_data' )->getFromTbl();
		foreach ( (array) $rows as $row ) {
			if ( empty( $row['setting_data'] ) ) {
				continue;
			}
			$decoded = woobewoo_pf_decode_settings( $row['setting_data'] );
			if ( is_array( $decoded ) && ! empty( $decoded['settings']['slug_format'] ) ) {
				$enabled = 1;
				break;
			}
		}
		update_option( 'wpf_slug_format_rewrite_active', $enabled, false );
		if ( (int) $prev !== (int) $enabled ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Version history model.
	 *
	 * @since 4.0.0
	 */
	public function getVersions() {
		return WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'versions' );
	}

	/**
	 * save.
	 *
	 * @version 4.0.0
	 */
	public function save( $data = array() ) {

		$id = isset( $data['id'] ) ? $data['id'] : false;

		$title         = ! empty( $data['title'] ) ? $data['title'] : gmdate( 'Y-m-d-h-i-s' );
		$data['title'] = $title;
		$duplicateId   = isset( $data['duplicateId'] ) ? $data['duplicateId'] : false;
		// already created filter
		if ( ! empty( $id ) && ! empty( $title ) ) {
			$data['id'] = (string) $id;
			// 4.0.0: keep a copy of the row before it changes (version history and undo).
			$this->getVersions()->snapshot( (int) $id );
			$statusUpdate = $this->updateById( $data, $id );
			if ( $statusUpdate ) {
				$this->getVersions()->snapshot( (int) $id );
				return $id;
			}
		} elseif ( empty( $id ) && ! empty( $title ) && empty( $duplicateId ) ) {  // empty filter
			$idInsert = $this->insert( $data );
			if ( $idInsert ) {
				if ( empty( $title ) ) {
					$title = (string) $idInsert;
				}
				$data['id'] = (string) $idInsert;
				$this->updateById( $data, $idInsert );
				$this->getVersions()->snapshot( (int) $idInsert );
			}
			return $idInsert;
		} elseif ( empty( $id ) && ! empty( $title ) && ! empty( $duplicateId ) ) {  // duplicate filter
			$duplicateData             = $this->getById( $duplicateId );
			$settings                  = woobewoo_pf_decode_settings( $duplicateData['setting_data'] );
			$duplicateData['settings'] = isset( $settings['settings'] ) && is_array( $settings['settings'] ) ? $settings['settings'] : array();
			// A copy looks like its source on the storefront: same engine (classic for a filter made before 4.0).
			if ( empty( $duplicateData['settings']['frontend_engine'] ) && class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
				$duplicateData['settings']['frontend_engine'] = WooBeWoo_PF_Frontend4::engine_of( (int) $duplicateId, $settings );
			}
			$duplicateData['title']    = isset( $title ) ? $title : 'untitled';
			$duplicateData['id']       = '';
			$idInsert                  = $this->insert( $duplicateData );
			if ( $idInsert ) {
				$this->getVersions()->snapshot( (int) $idInsert );
			}
			return $idInsert;
		}
		return false;
	}

	/**
	 * _dataSave.
	 *
	 * @version 3.4.6
	 */
	protected function _dataSave( $data, $update = false ) {
		$esettings = isset( $data['esettings'] ) ? WooBeWoo_PF_Utils::jsonDecode( $data['esettings'] ) : array();
		if ( ! empty( $esettings ) ) {
			$data['settings'] = array_merge( $esettings, ( isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array() ) );
		}

		$settings = isset( $data['settings'] ) ? $data['settings'] : array();

		// 4.0.0: every 4.0 save stores the storefront engine, so a row without one was written by 3.x (for example
		// while the owner had rolled back to 3.4.7) and WooBeWoo_PF_Frontend4::engine_of() keeps it on the classic engine.
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) && ( ! isset( $data['settings']['frontend_engine'] ) || '' === (string) $data['settings']['frontend_engine'] ) && class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
			// 4.0.1: filterable, so Free 4.0 with Pro 3.x keeps new filters on the engine that Pro 3.x extends.
			$engine = (string) apply_filters( 'woobewoo_pf_new_filter_engine', '4' );
			if ( $update && ! empty( $data['id'] ) ) {
				$row    = $this->getById( (int) $data['id'] );
				$engine = WooBeWoo_PF_Frontend4::engine_of( (int) $data['id'], $row ? woobewoo_pf_decode_settings( $row['setting_data'] ) : array() );
			}
			$data['settings']['frontend_engine'] = $engine;
		}
		// 4.1.3: on a site that started on 4.x the classic engine is not offered; a filter is stored as classic only
		// when it already was (set to classic before 4.1.3).
		if ( isset( $data['settings']['frontend_engine'] ) && in_array( (string) $data['settings']['frontend_engine'], array( 'legacy', 'classic' ), true ) && is_callable( array( 'WooBeWoo_PF_Frontend4', 'classic_available' ) ) && ! WooBeWoo_PF_Frontend4::classic_available() ) {
			$wasClassic = false;
			if ( ! empty( $data['id'] ) ) {
				$row        = $this->getById( (int) $data['id'] );
				$wasClassic = $row && 'legacy' === WooBeWoo_PF_Frontend4::stored_engine_of( (int) $data['id'], woobewoo_pf_decode_settings( $row['setting_data'] ) );
			}
			if ( ! $wasClassic ) {
				$data['settings']['frontend_engine'] = '4';
			}
		}
		// 4.1.3: Classic mode, every filter saved (builder, setup, duplicate) is stored as a classic filter.
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) && is_callable( array( 'WooBeWoo_PF_Frontend4', 'classic_mode' ) ) && WooBeWoo_PF_Frontend4::classic_mode() ) {
			$data['settings']['frontend_engine'] = 'legacy';
		}

		$data['settings']['filters']['order'] = isset( $settings['filters'] ) && isset( $settings['filters']['order'] ) ? $settings['filters']['order'] : '';
		$notEdit                              = array( 'filters' );
		foreach ( $data['settings'] as $key => $value ) {
			if ( ! in_array( $key, $notEdit ) && is_string( $value ) ) {
				$v                        = str_replace( '"', '&quot;', str_replace( '\"', '"', $value ) );
				$data['settings'][ $key ] = str_replace( "'", '&#039;', str_replace( "\'", "'", $v ) );
			}
		}
		$metaKeys          = $this->getDataFilterMetaKeys( $data['settings']['filters']['order'] );
		$data['meta_keys'] = count( $metaKeys ) > 0 ? implode( '|', $metaKeys ) : '';

		$data = WooBeWoo_PF_Dispatcher::applyFilters( 'woobewoo_pf_filter_settings_saving_data', $data, $settings, $update );

		$settingData          = array( 'settings' => $data['settings'] );
		$data['setting_data'] = addslashes( maybe_serialize( $settingData ) );
		// The table class puts string values into the SQL as they are and every caller passes an unslashed title
		// (WooBeWoo_PF_Req::get() unslashes): escape it here, or "Men's shoes" breaks the query.
		if ( isset( $data['title'] ) && is_string( $data['title'] ) ) {
			$data['title'] = esc_sql( $data['title'] );
		}

		$this->translateStrings( $data['settings'] );

		return $data;
	}

	/**
	 * WPML string translation.
	 *
	 * @version 4.1.3
	 */
	private function translateStrings( $data_settings ) {
		$filters_arr = json_decode( $data_settings['filters']['order'], true );

		// here goes others filter options strings
		if ( is_array( $filters_arr ) ) {
			foreach ( $filters_arr as $key => $filter ) {
				if ( isset( $filter['settings']['f_dropdown_first_option_text'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_dropdown_first_option_text'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_title'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_title'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_description'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_description'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_custom_title'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_custom_title'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_search_label'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_search_label'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_stock_statuses[in]'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_stock_statuses[in]'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_stock_statuses[out]'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_stock_statuses[out]'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_stock_statuses[on]'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_stock_statuses[on]'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_add_text'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_add_text'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_add_text5'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_add_text5'], '', 'woo-product-filter', true );
				}
				if ( isset( $filter['settings']['f_checkbox_label'] ) ) {
					woobewoo_pf_translate_string( $filter['settings']['f_checkbox_label'], '', 'woo-product-filter', true );
				}
			}
		}
		// here goes other plugin settings strings
		if ( empty( $data_settings['settings']['frontend_engine'] ) && is_callable( array( 'WooBeWoo_PF_Frontend4', 'get_translatable_settings' ) ) ) {
			$get_translatable_settings = WooBeWoo_PF_Frontend4::get_translatable_settings();
			$schema                    = WooBeWoo_PF_Frontend4::schema();
			foreach ( $get_translatable_settings as $key ) {
				$value = array_key_exists( $key, $data_settings ) ? (string) $data_settings[ $key ] : ( isset( $schema[ $key ]['default'] ) ? (string) $schema[ $key ]['default'] : '' );
				if ( '' !== trim( $value ) ) {
					woobewoo_pf_translate_string( $value, '', 'woo-product-filter', true );
				}
			}
		}
		if ( ! empty( $data_settings['filtering_button_word'] ) ) {
			woobewoo_pf_translate_string( $data_settings['filtering_button_word'], '', 'woo-product-filter', true );
		}
		if ( ! empty( $data_settings['show_clean_button_word'] ) ) {
			woobewoo_pf_translate_string( $data_settings['show_clean_button_word'], '', 'woo-product-filter', true );
		}
		if ( ! empty( $data_settings['hide_button_hide_text'] ) ) {
			woobewoo_pf_translate_string( $data_settings['hide_button_hide_text'], '', 'woo-product-filter', true );
		}
		if ( ! empty( $data_settings['hide_button_show_text'] ) ) {
			woobewoo_pf_translate_string( $data_settings['hide_button_show_text'], '', 'woo-product-filter', true );
		}
		if ( ! empty( $data_settings['text_no_products'] ) ) {
			woobewoo_pf_translate_string( $data_settings['text_no_products'], '', 'woo-product-filter', true );
		}
		if ( ! empty( $data_settings['enable_overlay_word'] ) && '1' == $data_settings['enable_overlay_word'] && ! empty( $data_settings['overlay_word'] ) ) {
			woobewoo_pf_translate_string( $data_settings['overlay_word'], '', 'woo-product-filter', true );
		}
		if ( ! empty( $data_settings['selected_params_clear'] ) && '1' == $data_settings['selected_params_clear'] && ! empty( $data_settings['selected_clean_word'] ) ) {
			woobewoo_pf_translate_string( $data_settings['selected_clean_word'], '', 'woo-product-filter', true );
		}
	}

	/**
	 * getDataFilterMetaKeys.
	 *
	 * @version 3.4.0
	 */
	public function getDataFilterMetaKeys( $filters, $save = true ) {
		$filters  = WooBeWoo_PF_Utils::jsonDecode( $filters );
		$metaKeys = array();
		if ( class_exists( 'WooCommerceB2B' ) && WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel()->get( 'use_wcb2b_prices' ) == 1 ) {
			foreach ( $filters as $filter ) {
				$filterId = $this->getFilterSetting( $filter, 'id' );
				if ( 'wpfPrice' == $filterId || 'wpfPriceRange' == $filterId ) {
					$metaKeys[] = 'wcb2b_product_group_prices';
					break;
				}
			}
		}

		$metaKeys = WooBeWoo_PF_Dispatcher::applyFilters( 'addCustomMetaKeys', $metaKeys, $filters );
		foreach ( $metaKeys as $k => $key ) {
			$metaKeys[ $k ] = strtolower( $key );
		}
		if ( $save && count( $metaKeys ) > 0 ) {
			$keysModel = WooBeWoo_PF_Frame::_()->getModule( 'meta' )->getModel( 'meta_keys' );
			if ( ! $keysModel->addFilterMetaKeys( $metaKeys ) ) {
				$this->pushError( $keysModel->getErrors() );
			}
		}
		return $metaKeys;
	}

	/**
	 * getFiltersMetaKeys.
	 *
	 * @version 3.4.0
	 */
	public function getFiltersMetaKeys( $id = 0, $deep = false ) {
		$keys = array();
		if ( ! $deep ) {
			if ( ! empty( $id ) ) {
				$this->addWhere( array( 'id' => $id ) );
			}
			$data = $this->setSelectFields( 'meta_keys' )->addWhere( "meta_keys is null OR meta_keys!=''" )->getFromTbl( array( 'return' => 'col' ) );

			foreach ( $data as $str ) {
				if ( is_null( $str ) ) {
					$deep = true;
					break;
				}
				$keys = array_merge( $keys, explode( '|', $str ) );
			}
		}
		if ( $deep ) {
			$keys = array();
			if ( ! empty( $id ) ) {
				$this->addWhere( array( 'id' => $id ) );
			}
			$data = $this->setSelectFields( 'id, setting_data' )->getFromTbl();
			foreach ( $data as $filter ) {
				$settings = woobewoo_pf_decode_settings( $filter['setting_data'] );
				$metaKeys = $settings && ! empty( $settings['settings']['filters']['order'] ) ?
					$this->getDataFilterMetaKeys( $settings['settings']['filters']['order'], false ) :
					array();

				$metaKeysLine = '';
				if ( ! empty( $metaKeys ) ) {
					$metaKeysLine = implode( '|', $metaKeys );
					$keys         = array_merge( $keys, $metaKeys );
				}
				if ( ! WooBeWoo_PF_Db::query( 'UPDATE `@__filters` SET meta_keys=%s WHERE id=%d', false, array( $metaKeysLine, (int) $filter['id'] ) ) ) {
					$this->pushError( WooBeWoo_PF_Db::getError() );
					return false;
				}
			}
		}
		return $keys;
	}
}
