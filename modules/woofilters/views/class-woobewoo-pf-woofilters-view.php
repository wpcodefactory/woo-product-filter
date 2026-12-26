<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Woofilters_View Class
 *
 * @version 4.0.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Woofilters_View extends WooBeWoo_PF_View {

	private static $uniqueBlockId  = 0;
	private static $filterOrderKey = 0;

	protected static $blockId      = '';
	protected static $filtersCss   = '';
	protected static $isLeerFilter = false;

	public $settings    = array( 'settings' => array() );
	public $proLink     = '';
	public $linkSetting = '';
	public $filter      = array( 'id' => 0 );

	protected static $currentSettings      = array();
	protected static $currentFilterRecount = false;

	/**
	 * Filters with Taxonomy base terms list.
	 * We collect it with paying attention on a current wp_query and filtering results.
	 *
	 * @var null|array
	 */
	public static $filterExistsTerms = null;

	/**
	 * Filters with Taxonomy base terms list.
	 * We collect it without paying attention on a current wp_query and filtering results.
	 *
	 * @var null|array
	 */
	public static $filterExistsTermsWithotFiltering = null;

	/**
	 * Exist Filters with user list.
	 * We collect it with paying attention on a current wp_query and filtering results.
	 *
	 * @var null|array
	 */
	public static $filterExistsUsers;

	/**
	 * Exist Filters with prices.
	 * We collect it with paying attention on a current wp_query and filtering results.
	 *
	 * @var null|array
	 */
	public static $filterExistsPrices;

	/**
	 * Filter id.
	 *
	 * @var int
	 */
	public $filterId;

	/**
	 * Post type product taxonomies dependency with standard product_cat as a keys.
	 *
	 * @var array
	 */
	public $taxonomyOptionality = array(
		'pwb-brand' => array(
			'thumbnail_id' => 'pwb_brand_image',
		),
	);

	/**
	 * Specifies filter blocks to add indexes to.
	 *
	 * @var array
	 */
	public $needIndex = array();

	public static $filterExistsTermsJS = '';

	public static $leer;

	public function setCurrentSettings( $settings ) {
		if ( ! isset( $settings['settings'] ) ) {
			$settings['settings'] = array();
		}
		self::$currentSettings = $settings;
	}

	/**
	 * getCurrentSettings.
	 *
	 * @version 3.4.0
	 */
	public function getCurrentSettings( $id = 0 ) {
		if ( ! empty( $id ) ) {
			$settings = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'settings' )->getFilterBlockSettings( $id );
			if ( ! isset( $settings['settings'] ) ) {
				$settings['settings'] = array();
			}
			self::$currentSettings = $settings;
		}
		return self::$currentSettings;
	}

	/**
	 * getTabContent.
	 *
	 * @version 3.4.0
	 */
	public function getTabContent() {
		$modPath = $this->getModule()->getModPath();
		$this->addWbwAdminAssets();
		WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-admin-woofilters-list', $modPath . 'js/admin.woofilters.list.js', array(), false, true );
		WooBeWoo_PF_Frame::_()->addJSVar(
			'woobewoo-pf-admin-woofilters-list',
			'wpfListData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'woobewoo-pf-save-nonce' ),
				'i18n'    => array(
					'newFilter'      => __( 'New filter', 'woo-product-filter' ),
					'newTitle'       => __( 'What should it be called?', 'woo-product-filter' ),
					'newBtn'         => __( 'Create and open the builder', 'woo-product-filter' ),
					'duplicate'      => __( 'Duplicate', 'woo-product-filter' ),
					'duplicateTitle' => __( 'Name for the copy', 'woo-product-filter' ),
					'duplicateBtn'   => __( 'Make the copy', 'woo-product-filter' ),
					'copy'           => __( 'copy', 'woo-product-filter' ),
					'defaultName'    => __( 'Shop filter', 'woo-product-filter' ),
					'saving'         => __( 'Saving…', 'woo-product-filter' ),
					'error'          => __( 'Something went wrong. Try again.', 'woo-product-filter' ),
					/* translators: %s: filter name */
					'confirmDelete'  => __( 'Delete "%s"? Its history goes with it.', 'woo-product-filter' ),
				),
			)
		);

		$options = WooBeWoo_PF_Frame::_()->getModule( 'options' );
		$tabs    = $options->getTabs();
		$import  = $options->getTabUrl( 'gopro' );
		foreach ( $tabs as $key => $t ) {
			if ( isset( $t['rail_group'] ) && 'setup' === $t['rail_group'] ) {
				$import = $options->getTabUrl( $key );
				break;
			}
		}
		$this->assign( 'importUrl', $import );
		$this->assign( 'setupUrl', $options->getTabUrl( 'setup' ) );
		$this->assign( 'addNewLink', $options->getTabUrl( 'woofilters' ) . '#new' );

		$filters = $this->getModel( 'woofilters' )->setOrderBy( 'id' )->setSortOrder( 'desc' )->getFromTbl();
		$this->assign( 'filtersList', is_array( $filters ) ? $filters : array() );
		$this->assign( 'versionsModel', $this->getModel( 'versions' ) );
		$this->assign( 'versionStats', $this->getModel( 'versions' )->statsForAll() );
		$counts = wp_count_posts( 'product' );
		$this->assign( 'productCount', isset( $counts->publish ) ? (int) $counts->publish : 0 );

		$setup = WooBeWoo_PF_Frame::_()->getModule( 'setup' );
		$this->assign( 'firstWeekCard', $setup ? $setup->getView()->getFirstWeekCard() : '' );

		// 4.1.2: one Pro strip under the list while Pro is not active.
		$proStrip = '';
		if ( ! WooBeWoo_PF_Frame::_()->isPro() && file_exists( WPF_MODULES_DIR . 'upgrade' . WPF_DS . 'class-woobewoo-pf-upgrade-screen.php' ) ) {
			require_once WPF_MODULES_DIR . 'upgrade' . WPF_DS . 'class-woobewoo-pf-upgrade-screen.php';
			$proStrip = WooBeWoo_PF_Upgrade_Screen::strip(
				'filters-list',
				__( 'Multi-color swatches, buttons, every slider style and search with suggestions', 'woo-product-filter' ),
				__( 'Pro adds the looks and blocks Free does not have, plus Insights on what shoppers looked for and could not find.', 'woo-product-filter' )
			);
		}
		$this->assign( 'proStrip', $proStrip );

		WooBeWoo_PF_Dispatcher::doAction( 'woobewoo_pf_admin_woofilters_list_enqueue_script' );

		return parent::getContent( 'woofiltersAdmin' );
	}

	/**
	 * 4.0 admin assets shared by the list and the builder: cards and the history drawer.
	 *
	 * @since 4.0.0
	 */
	public function addWbwAdminAssets() {
		$modPath = $this->getModule()->getModPath();
		WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-admin-wbw', $modPath . 'css/admin.wbw.css', array( 'woobewoo-pf-wbw-admin' ) );
		WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-admin-history', $modPath . 'js/admin.history.js', array(), false, true );
		WooBeWoo_PF_Frame::_()->addJSVar(
			'woobewoo-pf-admin-history',
			'wpfHistoryData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'woobewoo-pf-save-nonce' ),
				'i18n'    => array(
					'history'   => __( 'History', 'woo-product-filter' ),
					'intro'     => __( 'Every save is a version. Restoring makes a new version first, so nothing is ever lost.', 'woo-product-filter' ),
					'version'   => __( 'Version', 'woo-product-filter' ),
					'liveNow'   => __( 'Live now', 'woo-product-filter' ),
					'restore'   => __( 'Restore', 'woo-product-filter' ),
					'restoring' => __( 'Restoring…', 'woo-product-filter' ),
					'loading'   => __( 'Loading…', 'woo-product-filter' ),
					'empty'     => __( 'No versions yet. Save once and it appears here.', 'woo-product-filter' ),
					'close'     => __( 'Close history', 'woo-product-filter' ),
					'error'     => __( 'Something went wrong. Try again.', 'woo-product-filter' ),
				),
			)
		);
	}

	/**
	 * getEditTabContent.
	 *
	 * @version 3.4.0
	 */
	public function getEditTabContent( $idIn ) {
		if ( ! $this->getModule()->isWooCommercePluginActivated() ) {
			return;
		}
		$idIn     = isset( $idIn ) ? (int) $idIn : 0;
		$filter   = $this->getModel( 'woofilters' )->getById( $idIn );
		if ( ! $filter ) {
			return '<div class="wbw-main"><p class="wbw-text">' . esc_html__( 'This filter does not exist.', 'woo-product-filter' ) . '</p></div>';
		}
		$settings = function_exists( 'woobewoo_pf_decode_settings' ) ? woobewoo_pf_decode_settings( $filter['setting_data'] ) : woobewoo_pf_decode_settings( $filter['setting_data'] );
		$main     = isset( $settings['settings'] ) && is_array( $settings['settings'] ) ? $settings['settings'] : array();
		// Show (and save back) the engine the storefront really uses, so "Save" on a filter made before 4.0
		// keeps it on the classic engine instead of the builder's first option.
		if ( ( ! isset( $main['frontend_engine'] ) || '' === $main['frontend_engine'] ) && class_exists( 'WooBeWoo_PF_Frontend4' ) ) {
			$main['frontend_engine'] = WooBeWoo_PF_Frontend4::engine_of( $idIn, $settings );
		}
		// 4.1.3: Classic mode, the builder edits every filter as a classic one (and Save stores that).
		if ( is_callable( array( 'WooBeWoo_PF_Frontend4', 'classic_mode' ) ) && WooBeWoo_PF_Frontend4::classic_mode() ) {
			$main['frontend_engine'] = 'legacy';
		}
		$order    = empty( $main['filters']['order'] ) ? array() : WooBeWoo_PF_Utils::jsonDecode( $main['filters']['order'] );
		$preselect = isset( $main['filters']['preselect'] ) ? $main['filters']['preselect'] : '';
		unset( $main['filters'] );
		$modPath  = $this->getModule()->getModPath();

		require_once $this->getModule()->getModDir() . 'admin-schema.php';
		$schema = WooBeWoo_PF_Admin_Schema::build( $settings );

		$this->addWbwAdminAssets();
		WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-wbw-preview', WooBeWoo_PF_Frame::_()->getModule( 'templates' )->getModPath() . 'js/wbw-preview.js', array(), false, true );
		WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-admin-builder', $modPath . 'js/admin.builder.js', array( 'woobewoo-pf-wbw-preview' ), false, true );

		// Attributes, with fill numbers from the smart setup scan when it exists.
		$attributes = array();
		$setup      = WooBeWoo_PF_Frame::_()->getModule( 'setup' );
		$scan       = $setup ? $setup->getModel()->getScan() : false;
		$scanAttrs  = $scan ? $scan['attributes'] : array();
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( WooBeWoo_PF_Dispatcher::applyFilters( 'addCustomAttributes', wc_get_attribute_taxonomies() ) as $attr ) {
				$tax   = isset( $attr->attribute_name ) ? wc_attribute_taxonomy_name( $attr->attribute_name ) : '';
				$id    = (int) $attr->attribute_id;
				$terms = $tax && taxonomy_exists( $tax ) ? (int) wp_count_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) ) : 0;
				$with  = isset( $scanAttrs[ $tax ]['with_value'] ) ? (int) $scanAttrs[ $tax ]['with_value'] : null;
				$attributes[] = array(
					'id'         => $id ? $id : ( isset( $attr->attribute_slug ) ? $attr->attribute_slug : '' ),
					'label'      => $attr->attribute_label,
					'taxonomy'   => $tax,
					'terms'      => $terms,
					'with_value' => $with,
				);
			}
		}
		$customFields = array();
		foreach ( (array) $this->getModel( 'woofilters' )->getCustomFieldFilterOptions( 'product' ) as $key => $cf ) {
			$customFields[ $key ] = $cf['label'];
		}
		$blockNames = array();
		foreach ( (array) $this->getModel( 'woofilters' )->getAllFilters() as $key => $def ) {
			$blockNames[ $key ] = array( 'name' => $def['name'], 'enabled' => ! empty( $def['enabled'] ), 'unique' => ! empty( $def['unique'] ) );
			// The title the 4.0 storefront shows for a block without its own title ("Category", "Stock", "Seller"), so the builder list matches the shop.
			if ( class_exists( 'WooBeWoo_PF_Engine' ) && class_exists( 'WooBeWoo_PF_Frontend4' ) && 'wpfAttribute' !== $key ) {
				$probe = array( 'id' => $key, 'settings' => array() );
				$nb    = WooBeWoo_PF_Engine::normalize_block( $probe );
				if ( $nb && ! in_array( $nb['kind'], array( 'meta', 'text' ), true ) ) {
					$blockNames[ $key ]['shop'] = WooBeWoo_PF_Frontend4::block_title( $probe, $nb );
				}
			}
		}
		// Pro adds its own picture cards; "pro" cards render dimmed and link to Upgrade.
		$cards = array();
		foreach ( $schema['blockCards'] as $key => $card ) {
			$cards[ $key ] = array( 'id' => $key, 'label' => $card['label'], 'icon' => $card['icon'], 'pro' => ! empty( $card['pro'] ) ); // 4.1.4: the Brand block is Pro again.
		}
		$cards = apply_filters( 'woobewoo_pf_builder_block_cards', $cards, $settings );
		$svgKses = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getSvgKses();
		foreach ( $cards as $k => $c ) {
			$cards[ $k ]['icon'] = isset( $c['icon'] ) ? wp_kses( $c['icon'], $svgKses ) : ( isset( $c['svg'] ) ? wp_kses( $c['svg'], $svgKses ) : '' );
		}

		$stats   = $this->getModel( 'versions' )->statsForAll();
		$vs      = isset( $stats[ $idIn ] ) ? $stats[ $idIn ] : array( 'count' => 0, 'last' => '' );
		$isDraft = empty( $order ) || ! empty( $main['wbw_draft'] );
		$ago     = ! empty( $vs['last'] ) ? human_time_diff( strtotime( $vs['last'] . ' UTC' ), time() ) : '';
		/* translators: %s: time ago */
		$stateText = $isDraft ? esc_html__( 'Draft', 'woo-product-filter' ) : ( $ago ? sprintf( esc_html__( 'Live · saved %s ago', 'woo-product-filter' ), $ago ) : esc_html__( 'Live', 'woo-product-filter' ) );

		$options = WooBeWoo_PF_Frame::_()->getModule( 'options' );
		$shopUrl = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		$counts  = wp_count_posts( 'product' );
		$data    = array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'woobewoo-pf-save-nonce' ),
			'filterId'     => $idIn,
			'title'        => (string) $filter['title'],
			'settings'     => $main,
			'order'        => is_array( $order ) ? array_values( $order ) : array(),
			'preselect'    => $preselect,
			'schema'       => $schema,
			'attributes'   => $attributes,
			'sortby'       => $this->getModel( 'woofilters' )->getFilterLabels( 'SortBy' ),
			'instock'      => $this->getModel( 'woofilters' )->getFilterLabels( 'InStock' ),
			'customfields' => $customFields,
			'blockNames'   => $blockNames,
			'cards'        => array_values( $cards ),
			'shopUrl'      => $shopUrl,
			'filtersUrl'   => $options->getTabUrl( 'woofilters' ),
			'upgradeUrl'   => $options->getTabUrl( 'gopro' ),
			'isPro'        => (bool) WooBeWoo_PF_Frame::_()->isPro(),
			'pro'          => $this->builderProMoments(),
			'isDraft'      => $isDraft,
			'productCount' => isset( $counts->publish ) ? (int) $counts->publish : 0,
			'versions'     => (int) $vs['count'],
			'i18n'         => array(
				'saving'              => __( 'Saving…', 'woo-product-filter' ),
				'saved'               => __( 'Live · saved just now', 'woo-product-filter' ),
				'unsaved'             => __( 'Unsaved changes', 'woo-product-filter' ),
				'engine4Only'         => __( '4.0 engine only. Switch the engine at the top of this page to use it.', 'woo-product-filter' ),
				'classicOnly'         => __( 'Classic engine only. No effect with the 4.0 engine.', 'woo-product-filter' ),
				'engine4OnlyTip'      => __( 'Greyed out because this filter runs the Classic engine, which does not have this setting. Pick "New 4.0" in the Filter engine stripe at the top of this page to use it.', 'woo-product-filter' ),
				'classicOnlyTip'      => __( 'Greyed out because this filter runs the New 4.0 engine, which does not use this setting. Your old value is kept. To use it, pick "Classic 3.x" in the Filter engine stripe at the top of this page.', 'woo-product-filter' ),
				'offGroupClassic'     => __( 'Only for the Classic engine', 'woo-product-filter' ),
				'offGroupClassicHelp' => __( 'These do nothing while this filter runs New 4.0. They are kept, so nothing is lost if you switch back to Classic.', 'woo-product-filter' ),
				'offGroup4'           => __( 'Only for the New 4.0 engine', 'woo-product-filter' ),
				'offGroup4Help'       => __( 'These do nothing while this filter runs Classic. Pick New 4.0 at the top of this page to use them.', 'woo-product-filter' ),
				'addedTip'            => __( 'Already in this filter. Click it in the list above to change it.', 'woo-product-filter' ),
				'addAgain'            => __( 'Add another', 'woo-product-filter' ),
				'addAgainTip'         => __( 'Add another one, then tick the choices each block shows.', 'woo-product-filter' ),
				'proTip'              => __( 'This block comes with Pro. Click to see what Pro adds.', 'woo-product-filter' ),
				/* translators: 1: number of ticked choices, 2: number of choices */
				'pickedOf'            => __( '%1$s of %2$s on', 'woo-product-filter' ),
				'previewPlaced'       => __( 'Your shop page does not show filters by itself, so the preview placed this one above the products. To show it on the live shop, add its shortcode to that page.', 'woo-product-filter' ),
				'previewFailed'       => __( 'The preview could not update. Your changes are still here: press Save, then reload this page.', 'woo-product-filter' ),
				'error'               => __( 'Something went wrong. Try again.', 'woo-product-filter' ),
				'leave'               => __( 'You have unsaved changes.', 'woo-product-filter' ),
				/* translators: %s: number */
				'match'               => __( '%s products match. Updated as you change settings.', 'woo-product-filter' ),
				'matchNone'           => __( 'Updated as you change settings.', 'woo-product-filter' ),
			),
		);
		WooBeWoo_PF_Frame::_()->addJSVar( 'woobewoo-pf-admin-builder', 'wpfBuilderData', $data );

		/**
		 * Pro: enqueue builder assets (schema additions are made through `woobewoo_pf_admin_schema`).
		 *
		 * @since 4.0.0
		 */
		do_action( 'woobewoo_pf_builder_assets', $settings, $idIn );

		$this->assign( 'link', $options->getTabUrl( $this->getCode() ) );
		$this->assign( 'settings', $settings );
		$this->assign( 'filter', $filter );
		$this->assign( 'shopUrl', $shopUrl );
		$this->assign( 'stateText', $stateText );
		$this->assign( 'versionCount', (int) $vs['count'] );
		return parent::getContent( 'woofiltersEditAdmin' );
	}

	/**
	 * renderHtml.
	 *
	 * @version 3.4.6
	 */
	public function renderHtml( $params ) {
		$isWooCommercePluginActivated = $this->getModule()->isWooCommercePluginActivated();

		if ( ! $isWooCommercePluginActivated ) {
			return;
		}

		$id = isset( $params['id'] ) ? (int) $params['id'] : 0;
		if ( ! $id ) {
			return false;
		}

		$this->assign( 'filterId', $id );
		$this->filter['id'] = $id;

		// preview case
		if ( isset( $params['settings'] ) ) {
			$settings = $params;
		} else {
			$settings = $this->getCurrentSettings( $id );
		}

		// 4.0.0: the storefront engine 4 renders from the facet index and never touches the legacy meta index.
		if ( class_exists( 'WooBeWoo_PF_Frontend4' ) && is_array( $settings ) && WooBeWoo_PF_Frontend4::is_engine4( $id, $settings ) ) {
			return $this->renderHtml4( $id, $settings, $params );
		}

		WooBeWoo_PF_Frame::_()->getModule( 'meta' )->calcNeededMetaValues( true );

		if ( defined( 'WPF_FREE_REQUIRES' ) && version_compare( '1.4.9', WPF_FREE_REQUIRES, '==' ) ) {
			$preselects = WooBeWoo_PF_Dispatcher::applyFilters( 'addDefaultFilterData', array(), $id, $settings );
		} else {
			WooBeWoo_PF_Dispatcher::doAction( 'addDefaultFilterData', $id, $settings );
		}

		$recalculateFilters = $this->getFilterSetting( $settings['settings'], 'recalculate_filters', false );
		if ( '1' === WooBeWoo_PF_Req::getVar( 'wpf_skip' ) && ! $recalculateFilters ) {
			$fid = WooBeWoo_PF_Req::getVar( 'wpf_fid' );
			if ( $fid ) {
				$this->assign( 'html', '<div class="wpfExistsTermsJS" data-fid="' . absint( $fid ) . '"></div>' );
				return parent::getContent( 'woofiltersHtml' );
			}
			return false;
		}

		if ( ! $settings || empty( $settings['settings'] ) ) {
			return false;
		}
		$isWidget = $this->getFilterSetting( $params, 'mode', '' ) == 'widget';

		$module = $this->getModule();
		$mode   = $module->getRenderMode( $id, $settings, $isWidget );
		if ( empty( $mode ) ) {
			return false;
		}

		$html = '';

		$modPath = $module->getModPath();
		$module->setCurrentFilter( $id, $isWidget );

		$this->addRenderHtmlAssets( $modPath, $settings );
		$this->addPluginCustomStyles( $modPath, $this->isCustomStyle( $settings['settings'] ) );

		WooBeWoo_PF_Dispatcher::doAction( 'addScriptsContent', false, $settings );

		$viewId = $id . '_' . wp_rand( 0, 999999 );

		switch ( $mode ) {
			case 1: // category page
				$catObj = get_queried_object();
				$html   = $this->generateFiltersHtml( $settings, $viewId, $catObj->term_id );
				break;
			case 2: // shop page
				$html = $this->generateFiltersHtml( $settings, $viewId );
				break;
			case 3: // tag page
				$catObj = get_queried_object();
				$html   = $this->generateFiltersHtml( $settings, $viewId, false, false, array( 'product_tag' => $catObj->term_id ) );
				break;
			case 4: // brand page
				$catObj = get_queried_object();
				$html   = $this->generateFiltersHtml( $settings, $viewId, false, false, array( 'product_brand' => $catObj->term_id ) );
				break;
			case 5: // perfect brand page
				$catObj = get_queried_object();
				$html   = $this->generateFiltersHtml( $settings, $viewId, false, false, array( 'pwb-brand' => $catObj->term_id ) );
				break;
			case 6: // attribute page
				$catObj = get_queried_object();
				$html   = $this->generateFiltersHtml( $settings, $viewId, false, false, array( $catObj->taxonomy => $catObj->term_id ) );
				break;
			case 7: // vendor page
				$html = $this->generateFiltersHtml( $settings, $viewId, false, false, array( 'vendors' => $this->getVendor() ) );
				break;
			case 10: // shortcode and admin preview
			case 8: // product page
				$html = $this->generateFiltersHtml( $settings, $viewId, false, true );
				break;
			case 12: // all pages
				$catId = false;
				if ( is_product_category() ) {
					$catObj = get_queried_object();
					$catId  = $catObj->term_id;
				}
				$html = $this->generateFiltersHtml( $settings, $viewId, $catId, true );
				break;
			case 11: // brand page
				$catObj = get_queried_object();
				$html   = $this->generateFiltersHtml( $settings, $viewId, false, false, array( $catObj->taxonomy => $catObj->term_id ) );
				break;
		}
		$this->assign( 'viewId', $viewId );

		if (
			wp_doing_ajax() &&
			isset( $_REQUEST['action'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'brizy_shortcode_content' === sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			$cssLink = '<link rel="stylesheet" href="' . esc_url( $modPath . 'css/frontend.woofilters.css' ) . '" type="text/css">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
			if ( $this->isCustomStyle( $settings['settings'] ) ) {
				$cssLink .= '<link rel="stylesheet" href="' . esc_url( $modPath . 'css/custom.woofilters.css' ) . '" type="text/css">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
			}
			$cssLink = WooBeWoo_PF_Dispatcher::applyFilters( 'brizyEditorCssLinks', $cssLink, $settings, $modPath );
			$html    = $cssLink . $html;
		}

		$this->assign( 'html', $html );

		if ( wp_doing_ajax() ) {
			return $html;
		}

		return parent::getContent( 'woofiltersHtml' );
	}

	/**
	 * Engine 4 rendering: facet index counts, semantic markup, vanilla JS assets.
	 *
	 * @since 4.0.0
	 */
	public function renderHtml4( $id, $settings, $params ) {
		$isWidget = $this->getFilterSetting( $params, 'mode', '' ) == 'widget';
		$module   = $this->getModule();
		$preview  = isset( $params['settings'] );
		$mode     = $module->getRenderMode( $id, $settings, $isWidget );
		if ( empty( $mode ) && ! $preview ) {
			return false;
		}
		if ( ! isset( $settings['settings'] ) || ! is_array( $settings['settings'] ) ) {
			return false;
		}
		$module->setCurrentFilter( $id, $isWidget );
		if ( ! class_exists( 'WooBeWoo_PF_Frontend4_View' ) ) {
			require_once __DIR__ . WPF_DS . 'class-woobewoo-pf-frontend4-view.php';
		}
		$row    = $preview ? null : WooBeWoo_PF_Frontend4::filter( $id );
		$filter = array(
			'id'       => (int) $id,
			'title'    => $row ? $row['title'] : ( isset( $params['title'] ) ? $params['title'] : '' ),
			'settings' => $settings,
		);
		if ( $preview ) {
			// Wizard and builder previews (?wpf_preview=<draft>): the script filters against the draft, not a saved row.
			$draftId = sanitize_text_field( (string) WooBeWoo_PF_Req::getVar( 'wpf_preview', 'get' ) );
			if ( preg_match( '/^[a-z0-9]{8,32}$/', $draftId ) ) {
				$filter['draft'] = $draftId;
			}
		}
		$query  = WooBeWoo_PF_Query::from_request();
		$ctx    = WooBeWoo_PF_Frontend4::page_context( $settings );
		$engine = WooBeWoo_PF_Frontend4::make_engine( $filter, $query, $ctx );
		if ( ! WooBeWoo_PF_Frontend4::$current ) {
			WooBeWoo_PF_Frontend4::begin_request( $filter, $query, $ctx, $engine );
		}
		WooBeWoo_PF_Frontend4::enqueue( $filter );
		WooBeWoo_PF_Dispatcher::doAction( 'addScriptsContent', false, $settings );
		$view = new WooBeWoo_PF_Frontend4_View();
		$html = $view->render( $filter, $query, $engine, $ctx, array( 'uid' => (string) wp_rand( 0, 999999 ) ) );
		$html = WooBeWoo_PF_Dispatcher::applyFilters( 'woobewoo_pf_frontend4_html', $html, $filter, $query );
		$html = WooBeWoo_PF_Dispatcher::applyFilters( 'filtersHtml', $html );
		// Every attribute and text node is escaped where the view builds it; the legacy kses template would strip
		// the accessibility attributes (aria-valuetext, role=switch) and the <output> element.
		return $html;
	}

	/**
	 * Pro moments for the builder (Free only): locked looks per block, locked rows per block and for the whole
	 * filter, and the offer lines for the Pro dialog. Every item is a real Pro setting (woofilter-pro
	 * includes/class-woobewoo-pf-pro-schema.php); nothing here takes anything away from Free.
	 *
	 * @since 4.1.2
	 */
	private function builderProMoments() {
		if ( WooBeWoo_PF_Frame::_()->isPro() || ! file_exists( WPF_MODULES_DIR . 'upgrade' . WPF_DS . 'class-woobewoo-pf-upgrade-screen.php' ) ) {
			return null;
		}
		require_once WPF_MODULES_DIR . 'upgrade' . WPF_DS . 'class-woobewoo-pf-upgrade-screen.php';
		$lines = WooBeWoo_PF_Upgrade_Screen::lines();

		$r = array(
			'colors4' => array( __( 'Multi-color swatches', 'woo-product-filter' ), __( 'Up to four colors per value, for two-tone and patterned products.', 'woo-product-filter' ) ),
			'buttons' => array( __( 'Buttons in your own colors', 'woo-product-filter' ), __( 'Shape, size and colors for normal and pressed buttons.', 'woo-product-filter' ) ),
			'abc'     => array( __( 'A to Z letter index above the list', 'woo-product-filter' ), __( 'Long lists jump to a letter.', 'woo-product-filter' ) ),
			'group'   => array( __( 'Group blocks with AND or OR', 'woo-product-filter' ), __( 'Blocks with the same group name are combined the way you pick.', 'woo-product-filter' ) ),
			'images'  => array( __( 'Show the category pictures', 'woo-product-filter' ), __( 'A picture next to each category.', 'woo-product-filter' ) ),
			'desc'    => array( __( 'Show the brand description', 'woo-product-filter' ), __( 'The brand text under its name.', 'woo-product-filter' ) ),
			'skins'   => array( __( 'Every slider style', 'woo-product-filter' ), __( 'Slider skins, your color, a scale, and the lowest and highest price labels.', 'woo-product-filter' ) ),
			'minmax'  => array( __( 'Set the lowest and highest price by hand', 'woo-product-filter' ), __( 'And start with that range picked.', 'woo-product-filter' ) ),
			'under'   => array( __( 'Add "Under" and "Over" ranges', 'woo-product-filter' ), __( 'With your own words for each range.', 'woo-product-filter' ) ),
			'stars'   => array( __( 'Star colors and size', 'woo-product-filter' ), __( 'And "3 stars" can mean exactly 3, not 3 and up.', 'woo-product-filter' ) ),
			'switch'  => array( __( 'Switch look in your own colors', 'woo-product-filter' ), __( 'An on/off switch instead of a tick box.', 'woo-product-filter' ) ),
			// 4.1.4: back in Pro (Pro in 3.x, free in 4.0).
			'tree'    => array( __( 'Fold subcategories under their parent', 'woo-product-filter' ), __( 'A tree that opens and closes, with the levels you pick open.', 'woo-product-filter' ) ),
			'sort'    => array( __( 'Starting sort', 'woo-product-filter' ), __( 'The shop opens sorted your way, for example newest first.', 'woo-product-filter' ) ),
			'dsearch' => array( __( 'Search box in the dropdown', 'woo-product-filter' ), __( 'Long dropdowns get a box to type in.', 'woo-product-filter' ) ),
			'muldrop' => array( __( 'Multiple choice dropdown', 'woo-product-filter' ), __( 'A dropdown where shoppers tick several values.', 'woo-product-filter' ) ),
		);
		$rows = array(
			'wpfAttribute'    => array( 'colors4', 'buttons', 'abc', 'group' ),
			'wpfTags'         => array( 'colors4', 'buttons', 'abc', 'group' ),
			'wpfCategory'     => array( 'images', 'tree', 'muldrop', 'dsearch', 'buttons', 'abc', 'group' ),
			'wpfBrand'        => array( 'desc', 'buttons', 'abc', 'group' ),
			'wpfPerfectBrand' => array( 'images', 'tree', 'desc', 'buttons', 'abc', 'group' ),
			'wpfAuthor'       => array( 'muldrop', 'dsearch', 'buttons', 'group' ),
			'wpfSortBy'       => array( 'sort' ),
			'wpfCustomField'  => array( 'buttons', 'group' ),
			'wpfPrice'        => array( 'skins', 'minmax' ),
			'wpfPriceRange'   => array( 'under' ),
			'wpfRating'       => array( 'stars' ),
			'wpfInStock'      => array( 'switch' ),
			'wpfOnSale'       => array( 'switch' ),
			'wpfFeatured'     => array( 'switch' ),
		);
		$blockRows = array();
		foreach ( $rows as $block => $ids ) {
			foreach ( $ids as $id ) {
				$blockRows[ $block ][] = array( 'id' => $id, 'title' => $r[ $id ][0], 'help' => $r[ $id ][1] );
			}
		}
		return array(
			// Looks Pro adds to each block (same list as the Pro schema's displayFor); the builder drops the ones Free already has.
			'looks'      => array(
				'wpfAttribute'    => array( 'chips', 'squares', 'swatches', 'colors', 'buttons', 'switch', 'slider' ),
				'wpfTags'         => array( 'chips', 'swatches', 'colors', 'buttons' ),
				'wpfCategory'     => array( 'chips', 'buttons' ),
				'wpfBrand'        => array( 'buttons' ),
				'wpfPerfectBrand' => array( 'chips', 'buttons' ),
				'wpfAuthor'       => array( 'chips', 'buttons' ),
				'wpfCustomField'  => array( 'chips', 'buttons' ),
				'wpfInStock'      => array( 'toggle', 'switch' ),
				'wpfOnSale'       => array( 'toggle', 'switch' ),
				'wpfFeatured'     => array( 'toggle', 'switch' ),
			),
			'lookLabels' => array(
				'chips'    => __( 'Chips', 'woo-product-filter' ),
				'squares'  => __( 'Squares', 'woo-product-filter' ),
				'swatches' => __( 'Swatches', 'woo-product-filter' ),
				'toggle'   => __( 'Toggle', 'woo-product-filter' ),
				'colors'  => __( 'Multi-color swatches', 'woo-product-filter' ),
				'buttons' => __( 'Buttons', 'woo-product-filter' ),
				'switch'  => __( 'Switch', 'woo-product-filter' ),
				'slider'  => __( 'Slider', 'woo-product-filter' ),
			),
			'rows'       => $blockRows,
			'main'       => array(
				array( 'id' => 'chips', 'title' => __( 'Picked values as chips', 'woo-product-filter' ), 'help' => __( 'Each pick shows above the products with an x to remove it.', 'woo-product-filter' ) ),
				array( 'id' => 'drawer', 'title' => __( 'Phone drawer', 'woo-product-filter' ), 'help' => __( 'On phones the filter opens from a "Filters" button, with the count of picks.', 'woo-product-filter' ) ),
				array( 'id' => 'finder', 'title' => __( 'Step by step finder', 'woo-product-filter' ), 'help' => __( 'One question at a time, for gift finders and part finders.', 'woo-product-filter' ) ),
				array( 'id' => 'accordion', 'title' => __( 'One block open at a time', 'woo-product-filter' ), 'help' => __( 'Opening a block folds the others.', 'woo-product-filter' ) ),
				array( 'id' => 'variations', 'title' => __( 'Show each variation as its own product', 'woo-product-filter' ), 'help' => __( 'A red 42 and a blue 42 become two cards in the grid.', 'woo-product-filter' ) ),
				array( 'id' => 'loader', 'title' => __( 'Loader icon and color', 'woo-product-filter' ), 'help' => __( 'Pick the spinner shoppers see while results load.', 'woo-product-filter' ) ),
				array( 'id' => 'anypage', 'title' => __( 'Filters on any page', 'woo-product-filter' ), 'help' => __( 'Not only the shop and category pages: landing pages, posts, anywhere.', 'woo-product-filter' ) ),
				array( 'id' => 'insights', 'title' => __( 'Insights for this filter', 'woo-product-filter' ), 'help' => __( 'What shoppers picked, what found nothing, and revenue per filter.', 'woo-product-filter' ) ),
				array( 'id' => 'merch', 'title' => __( 'Merchandising in filtered results', 'woo-product-filter' ), 'help' => __( 'Pin, boost and bury products, for example "boost in stock".', 'woo-product-filter' ) ),
				array( 'id' => 'words', 'title' => __( 'Plain words bar', 'woo-product-filter' ), 'help' => __( 'Shoppers type "red shoes under $100" and the filter picks the chips.', 'woo-product-filter' ) ),
			),
			'buy'        => WooBeWoo_PF_Upgrade_Screen::pricingUrl( 'builder' ),
			'from'       => $lines['from'],
			'sites'      => $lines['sites'],
			'refund'     => $lines['refund'],
			'i18n'       => array(
				'kicker'    => __( 'More options', 'woo-product-filter' ),
				/* translators: %s: feature name */
				'title'     => __( '%s comes with Pro', 'woo-product-filter' ),
				'get'       => __( 'Get Pro', 'woo-product-filter' ),
				'notNow'    => __( 'Not now', 'woo-product-filter' ),
				'pill'      => __( 'Pro', 'woo-product-filter' ),
				'blockText' => __( 'This block is part of Pro. Your filter keeps working without it.', 'woo-product-filter' ),
				/* translators: %s: block name */
				'movedBlock' => __( 'The %s block is part of Pro since 4.1.4, as it was before 4.0. Shoppers do not see it now; the rest of the filter keeps working.', 'woo-product-filter' ),
			),
		);
	}

	private function getVendor() {
		if ( class_exists( 'WC_Vendors' ) ) {
			$vendor_shop = urldecode( get_query_var( 'vendor_shop' ) );
			return WCV_Vendors::get_vendor_id( $vendor_shop );
		}

		if ( is_plugin_active( 'dokan-lite/dokan.php' ) ) {
			$custom_store_url = dokan_get_option( 'custom_store_url', 'dokan_general', 'store' );
			return get_query_var( $custom_store_url );
		}
	}

	/**
	 * Find display custom style status.
	 *
	 * @param array $settings
	 *
	 * @return bool
	 */
	public function isCustomStyle( $settings = array() ) {
		$isCustomStyle = false;

		if ( $settings ) {
			$isCustomStyle = $this->getFilterSetting( $settings, 'disable_plugin_styles', false );
			if ( $isCustomStyle ) {
				$isCustomStyle = false;
			} else {
				$isCustomStyle = true;
			}
		}

		return $isCustomStyle;
	}

	/**
	 * Add common styles and scripts.
	 *
	 * @version 3.4.0
	 *
	 * @param string $modPath
	 */
	public function addCommonAssets( $modPath, $settings = array() ) {
		$options = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel( 'options' )->getAll();
		WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-frontend-filters', $modPath . 'css/frontend.woofilters.css' );
		WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-frontend-filters', $modPath . 'js/frontend.woofilters.js' );

		if ( isset( $options['content_accessibility'] ) && '1' === $options['content_accessibility']['value'] ) {
			WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-frontend-filters-accessibility', $modPath . 'css/frontend.woofilters.accessibility.css' );
		}

		$forFilter = ! empty( $settings );
		$order     = empty( $settings['filters']['order'] ) ? '' : $settings['filters']['order'];

		if ( is_admin() || ! $forFilter || strpos( $order, 'mul_dropdown' ) ) {
			WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-frontend-multiselect', $modPath . 'css/frontend.multiselect.css' );
			WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-frontend-multiselect', $modPath . 'js/frontend.multiselect.js' );
			$selectedTitle = ( isset( $options['selected_title']['value'] ) && '' !== $options['selected_title']['value'] ) ? $options['selected_title']['value'] : 'selected';
			WooBeWoo_PF_Frame::_()->addJSVar( 'woobewoo-pf-frontend-multiselect', 'wpfMultySelectedTraslate', ' ' . esc_attr( $selectedTitle ) );
		}

		$slider = ( is_admin() || ! $forFilter || ( strpos( $order, '"wpfPrice"' ) || strpos( $order, '"slider"' ) ) );
		WooBeWoo_PF_Frame::_()->getModule( 'templates' )->loadJqueryUi( $slider );
		if ( $forFilter && $this->getFilterSetting( $settings, 'initialise_immediately', false, 1 ) == 1 ) {
			WooBeWoo_PF_Frame::_()->addJSVar( 'woobewoo-pf-frontend-filters', 'wpIinitialiseImmediately', '1' );
		}
	}

	/**
	 * Add assets  to render html(shortcode and widget).
	 *
	 * @version 3.4.0
	 *
	 * @param string $modPath
	 */
	public function addRenderHtmlAssets( $modPath, $settings = array() ) {
		WooBeWoo_PF_Frame::_()->getModule( 'templates' )->loadCoreJs();

		$settings = $this->getFilterSetting( $settings, 'settings', array() );
		$order    = empty( $settings['filters']['order'] ) ? '' : $settings['filters']['order'];

		$forFilter = ! empty( $settings );
		if ( is_admin() || ! $forFilter || ( strpos( $order, '"wpfPrice"' ) || strpos( $order, '"slider"' ) ) ) {
			WooBeWoo_PF_Frame::_()->addScript( 'jquery-ui-slider' );
		}
		WooBeWoo_PF_Frame::_()->addScript( 'jquery-touch-punch' );

		$this->addCommonAssets( $modPath, $settings );

		$options = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel( 'options' )->getAll();
		$loader  = ( ( isset( $options['loader_enable'] ) && isset( $options['loader_enable']['value'] ) && ! empty( $options['loader_enable']['value'] ) )
			|| ( $this->getFilterSetting( $settings, 'filter_loader_icon_onload_enable' ) == 1 )
			|| ( ( $this->getFilterSetting( $settings, 'enable_overlay' ) == 1 ) && ( $this->getFilterSetting( $settings, 'enable_overlay_icon' ) == 1 ) ) );
		if ( $loader ) {
			WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-loaders', $modPath . 'css/loaders.css' );
		}
		WooBeWoo_PF_Frame::_()->addJSVar( 'woobewoo-pf-frontend-filters', 'url', admin_url( 'admin-ajax.php' ) );
		if ( $this->getFilterSetting( $settings, 'disable_fontawesome_loading', false, 1 ) != 1 ) {
			WooBeWoo_PF_Frame::_()->getModule( 'templates' )->loadFontAwesome();
		}

		if ( isset( $options['move_sidebar'] ) && isset( $options['move_sidebar']['value'] ) && ! empty( $options['move_sidebar']['value'] ) ) {
			WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-move-sidebar', $modPath . 'css/move.sidebar.css' );
		}

		// 4.0.0: look presets. 4.1.4: the phone drawer and the Chips / Swatches looks are Pro again (Pro queues them).
		$wbwStyle = empty( $settings['wbw_style'] ) ? '' : $settings['wbw_style'];
		if ( $wbwStyle ) {
			WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-frontend-styles', $modPath . 'css/frontend.styles.css' );
		}
	}

	/**
	 * Add plugin custom styles.
	 *
	 * @version 3.4.0
	 *
	 * @param string $modPath
	 * @param bool   $isCustomStyle
	 *
	 * @return void
	 */
	public function addPluginCustomStyles( $modPath, $isCustomStyle ) {
		$params = WooBeWoo_PF_Req::get( 'get' );
		if ( $isCustomStyle && ( ! is_admin() || ( isset( $params['page'] ) && 'wpf-filters' === $params['page'] ) ) ) {
			WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-custom-filters', $modPath . 'css/custom.woofilters.css' );
		}
	}

	protected function setUniqueBlockId( $key ) {
		self::$filterOrderKey = $key;
		++self::$uniqueBlockId;
		self::$blockId = 'wpfBlock_' . self::$uniqueBlockId;
	}

	/**
	 * For now after render we run once filtering, in order to display products on custom page.
	 *
	 * @version 3.3.0
	 */
	public function renderProductsListHtml( $params ) {
		$html  = '<div class="woocommerce wpfNoWooPage">';
		$html .= '<p class="woocommerce-result-count"></p>';
		$html .= '<ul class="products columns-4"></ul>';
		$html .= '<nav class="woocommerce-pagination"></nav>';
		if ( WooBeWoo_PF_Req::getVar( 'wpf_skip' ) != '1' ) {
			wp_add_inline_script(
				'woobewoo-pf-frontend-filters',
				'jQuery(function($){
				setTimeout(function() {
					$("body").trigger("wpffiltering");
				}, 1000);
			});',
				'after'
			);
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Set existing individual filter items to appropriate properties.
	 *
	 * @param array $order
	 * @param array $prodCatId
	 * @param array $querySettings
	 */
	public function setFilterExistsItems( $order, $prodCatId = false, $querySettings = array(), $settings = array() ) {
		if ( is_null( self::$filterExistsTerms ) ) {
			$module          = $this->getModule();
			$currentSettings = $this->getCurrentSettings();
			$taxonomies      = $module->getFilterTaxonomies( $order, false, $currentSettings['settings'] );
			$itemList        = $module->getFilterExistsItems( null, $taxonomies, null, $prodCatId, $order, false, $currentSettings['settings'], $settings );

			self::$filterExistsTermsJS              = isset( $itemList['existsTermsJS'] ) ? $itemList['existsTermsJS'] : false;
			self::$filterExistsTerms                = isset( $itemList['exists'] ) ? $itemList['exists'] : false;
			self::$filterExistsTermsWithotFiltering = isset( $itemList['all'] ) ? $itemList['all'] : self::$filterExistsTerms;
			self::$filterExistsUsers                = isset( $itemList['existsUsers'] ) ? $itemList['existsUsers'] : array();
			self::$filterExistsPrices               = isset( $itemList['existsPrices'] ) ? $itemList['existsPrices'] : array();
			self::$currentFilterRecount             = $module->isFiltered( false ) ? $this->getFilterSetting( $currentSettings['settings'], 'filter_recount', false ) : true;

		}

		return self::$filterExistsTerms;
	}

	public function resetFilterExistsTerms() {
		self::$filterExistsTerms = null;
	}

	public function setFilterCss( $css ) {
		self::$filtersCss .= $css;
	}

	public function resetFiltersCss() {
		self::$filtersCss = '';
	}

	public function setLeerFilter( $leer ) {
		self::$isLeerFilter = $leer;
	}

	/**
	 * generateFiltersHtml.
	 *
	 * @version 3.4.7
	 */
	public function generateFiltersHtml( $filterSettings, $viewId, $prodCatId = false, $noWooPage = false, $taxonomies = array() ) {
		$this->setCurrentSettings( $filterSettings );
		$this->resetFiltersCss();

		$settingsOriginal = $filterSettings;
		$filtersOrder     = WooBeWoo_PF_Utils::jsonDecode( $filterSettings['settings']['filters']['order'] );

		// determines if there are identical names of blocks that need to be added an index
		$filterName = array();
		foreach ( $filtersOrder as $filter ) {
			$name = ( isset( $filter['name'] ) ) ? $filter['name'] : '';
			if ( '' !== $name ) {
				if ( in_array( $name, $filterName ) ) {
					$this->needIndex[] = $name;
				} else {
					$filterName[] = $name;
				}
			}
		}

		$buttonsPosition        = ( ! empty( $filterSettings['settings']['main_buttons_position'] ) ) ? $filterSettings['settings']['main_buttons_position'] : 'bottom';
		$buttonsOrder           = ( ! empty( $filterSettings['settings']['main_buttons_order'] ) ) ? $filterSettings['settings']['main_buttons_order'] : 'left';
		$showCleanButton        = ( ! empty( $filterSettings['settings']['show_clean_button'] ) ) ? $filterSettings['settings']['show_clean_button'] : false;
		$showFilteringButton    = ( ! empty( $filterSettings['settings']['show_filtering_button'] ) ) ? $filterSettings['settings']['show_filtering_button'] : false;
		$filterButtonWord       = ( ! empty( $filterSettings['settings']['filtering_button_word'] ) ) ?
			woobewoo_pf_translate_string( $filterSettings['settings']['filtering_button_word'] ) :
			esc_html__( 'Filter', 'woo-product-filter' );
		$clearButtonWord        = ( $showCleanButton && ! empty( $filterSettings['settings']['show_clean_button_word'] ) ) ?
			woobewoo_pf_translate_string( $filterSettings['settings']['show_clean_button_word'] ) :
			esc_html__( 'Clear', 'woo-product-filter' );
		// 4.0.2: a filter saved by the 4.0 builder has no key until the switch is touched; the builder shows it on.
		if ( ! isset( $filterSettings['settings']['enable_ajax'] ) ) {
			$filterSettings['settings']['enable_ajax'] = '1';
		}
		$enableAjax             = ( ! empty( $filterSettings['settings']['enable_ajax'] ) ) ? $filterSettings['settings']['enable_ajax'] : 0;
		$forceShowCurrentFilter = ( isset( $filterSettings['settings']['force_show_current'] ) ) ? $filterSettings['settings']['force_show_current'] : 0;

		$filterSettings['settings']['shop_base_url'] = get_permalink( get_option( 'woocommerce_shop_page_id' ) );

		global $wp_query;

		$postPerPage = function_exists( 'wc_get_default_products_per_row' ) ?
			apply_filters( 'loop_shop_per_page', wc_get_default_products_per_row() * wc_get_default_product_rows_per_page() ) : // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			get_option( 'posts_per_page' );
		$options     = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel( 'options' )->getAll();
		if ( isset( $options['count_product_shop'] ) && isset( $options['count_product_shop']['value'] ) && ! empty( $options['count_product_shop']['value'] ) ) {
			$postPerPage = $options['count_product_shop']['value'];
		}

		$paged = isset( $wp_query->query_vars['paged'] ) ? $wp_query->query_vars['paged'] : 1;
		// get all link
		if ( empty( $this->getModule()->mainWCQuery ) ) {
			$base   = esc_url_raw( add_query_arg( 'product-page', '%#%', false ) );
			$format = '?product-page=%#%';
		} else {
			$base   = esc_url_raw( str_replace( 999999999, '%#%', remove_query_arg( 'add-to-cart', get_pagenum_link( 999999999, false ) ) ) );
			$format = '';
		}
		// get only base link, remove all query params
		$base = explode( '?', $base );
		$base = $base[0];
		if ( ! empty( $format ) ) {
			$base .= $format;
		}

		$paginationBase = $this->getPaginationBase();

		$settings = $this->getFilterSetting( $settingsOriginal, 'settings', array() );

		$querySettings = array(
			'posts_per_page' => $postPerPage,
			'posts_per_row'  => $this->getFilterSetting( $settings, 'columns_product_shop', '', true ),
			'paged'          => $paged,
			'base'           => $base,
			'format '        => $format,
			'page_id'        => $this->wpfGetPageId(),
			'paginate_base'  => empty( $paginationBase['base'] ) ? '' : $paginationBase['base'],
			'paginate_type'  => empty( $paginationBase['type'] ) ? '' : $paginationBase['type'],
		);

		$allProductsFiltering = $this->getFilterSetting( $settings, 'all_products_filtering', false );

		if ( $prodCatId ) {
			$querySettings['product_category_id'] = $prodCatId;
		}
		if ( $allProductsFiltering ) {
			$prodCatId = false;
		}

		if ( ! $allProductsFiltering && ! empty( $taxonomies ) ) {
			foreach ( $taxonomies as $tax => $value ) {
				switch ( $tax ) {
					case 'product_tag':
						$querySettings['product_tag'] = $value;
						break;
					case 'product_brand':
						$querySettings = WooBeWoo_PF_Dispatcher::applyFilters(
							'woobewoo_pf_add_product_brand_query',
							$querySettings,
							$value
						);
						break;
					case 'pwb-brand':
						$querySettings['pwb-brand'] = $value;
						break;
					case 'vendors':
						$querySettings['vendors'] = $value;
						break;
					default:
						if ( ! empty( $value ) ) {
							$querySettings['tax_page'] = array(
								'taxonomy' => $tax,
								'term'     => $value,
							);
						}
						break;
				}
			}
		}
		// 4.0.2: '[' and ']' are written as entities in the JSON attributes. They carry request values (the search
		// term in the prefilter, the current path) and the block output is passed through do_shortcode() again
		// (widget_block_content, the_content). The browser decodes them back for the script.
		$jsonAttrBrackets = array(
			'[' => '&#91;',
			']' => '&#93;',
		);
		$querySettingsStr = strtr( htmlentities( WooBeWoo_PF_Utils::jsonEncode( $querySettings ), ENT_COMPAT ), $jsonAttrBrackets );
		unset( $filterSettings['settings']['styles'] );
		$filterSettings = strtr( htmlentities( WooBeWoo_PF_Utils::jsonEncode( $filterSettings ), ENT_COMPAT ), $jsonAttrBrackets );
		$noWooPageData  = '';
		if ( $noWooPage ) {
			$noWooPageData = 'data-nowoo="true"';
		}

		$isMobile = WooBeWoo_PF_Utils::isMobile();
		$filterId = 'wpfMainWrapper-' . $viewId;

		if ( 'right' === $buttonsOrder ) {
			$this->setFilterCss( '#' . $filterId . ' .wpfFilterButtons:after{content:"";display:table;width:100%;clear:both;}' );
			$this->setFilterCss( '#' . $filterId . ' .wpfFilterButton.wpfButton,#' . $filterId . ' .wpfClearButton.wpfButton{float:right;}' );
		}

		$paddingChildList = (int) $this->getFilterSetting( $settings, 'padding_child_list', false );
		if ( $paddingChildList ) {
			$this->setFilterCss( "#{$filterId} .wpfFilterContent ul ul {padding-inline-start:{$paddingChildList}px;}" );
		}

		$proAttributes  = WooBeWoo_PF_Dispatcher::applyFilters( 'getProAttributes', '', $settings );
		$defaultWCQuery = $this->getFilterSetting( $settings, 'third_party_prefilter', false, true ) ? $this->getModule()->defaultWCQuery : '';
		$defaultQueryJs = ( empty( $defaultWCQuery ) || is_null( $defaultWCQuery ) ) ? '' : WooBeWoo_PF_Utils::jsonEncode( $defaultWCQuery );

		$html = '<div class="wpfMainWrapper" id="' . $filterId .
				'" data-viewid="' . $viewId .
				'" data-filter="' . explode( '_', $viewId )[0] .
				( $forceShowCurrentFilter ? '" data-force="' . $forceShowCurrentFilter : '' ) .
				'" data-settings="' . $querySettingsStr .
				'" data-default-query="' . ( '' === $defaultQueryJs ? '' : strtr( htmlentities( $defaultQueryJs, ENT_COMPAT ), $jsonAttrBrackets ) ) .
				// 4.0.1: the AJAX endpoint accepts the prefilter only with this signature.
				( '' === $defaultQueryJs ? '' : '" data-default-query-sig="' . esc_attr( WooBeWoo_PF_Woofilters::defaultQuerySig( (int) explode( '_', $viewId )[0], $defaultQueryJs ) ) ) .
				'" data-filter-settings="' . $filterSettings . '" ' . $noWooPageData . $proAttributes .
				// 4.1.1: the storefront scripts act only on wrappers whose token the page lists (see root_token()).
				( class_exists( 'WooBeWoo_PF_Frontend4' ) ? ' data-wpf-root="' . esc_attr( WooBeWoo_PF_Frontend4::root_token() ) . '"' : '' ) .
				'>';

		$html = WooBeWoo_PF_Dispatcher::applyFilters( 'addHtmlBeforeFilter', $html, $settings, $viewId );

		if ( ( 'top' === $buttonsPosition || 'both' === $buttonsPosition ) && ( $showFilteringButton || $showCleanButton ) ) {
			$html .= '<div class="wpfFilterButtons wpfFilterButtonsTop">';

			if ( $showFilteringButton ) {
				$html .= '<button class="wpfFilterButton wpfButton">' . $filterButtonWord . '</button>';
			}
			if ( $showCleanButton ) {
				$html .= '<button class="wpfClearButton wpfButton">' . $clearButtonWord . '</button>';
			}
			$html .= '</div>';
		}
		if ( ! empty( $settings['styles']['button_block_float'] ) ) {
			$html .= '<div class="wpfClear"></div>';
		}
		$width = false;
		$units = false;
		if ( $isMobile ) {
			$width = $this->getFilterSetting( $settings, 'filter_width_mobile', false, true );
			$units = $this->getFilterSetting( $settings, 'filter_width_in_mobile', false, false, array( '%', 'px' ) );
		}
		if ( ! $width || ! $units ) {
			$width = $this->getFilterSetting( $settings, 'filter_width', '100', true );
			$units = $this->getFilterSetting( $settings, 'filter_width_in', '%', false, array( '%', 'px' ) );
		}

		$mobileBreakpointWidth = $this->getMobileBreakpointValue( $settings );
		if ( $mobileBreakpointWidth ) {
			$width = '100';
			$units = '%';
		}

		$this->setFilterCss( '#' . $filterId . '{position:relative;width:' . $width . $units . ';}' );

		$width = false;
		$units = false;
		if ( $isMobile ) {
			$width = $this->getFilterSetting( $settings, 'filter_block_width_mobile', false, true );
			$units = $this->getFilterSetting( $settings, 'filter_block_width_in_mobile', false, false, array( '%', 'px' ) );
		}
		if ( ! $width || ! $units ) {
			$width = $this->getFilterSetting( $settings, 'filter_block_width', '100', true );
			$units = $this->getFilterSetting( $settings, 'filter_block_width_in', '%', false, array( '%', 'px' ) );
		}

		if ( $mobileBreakpointWidth ) {
			$blockWidth = '100%';
		} else {
			$blockWidth = $width . $units;
		}

		$blockHeight     = $this->getFilterSetting( $settingsOriginal['settings'], 'filter_block_height', false, true );
		$showImmediately = $this->getFilterSetting( $settingsOriginal['settings'], 'show_filter_immediately' ) == '1';
		if (
			! $showImmediately &&
			wp_doing_ajax() &&
			isset( $_REQUEST['action'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'brizy_shortcode_content' === sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			$showImmediately = true;
		}
		$blockStyle =
			( $showImmediately ? '' : 'visibility:hidden;' ) .
			'width:' . $blockWidth . ';' .
			( '100%' == $blockWidth ? '' : 'float:left;' ) .
			( $blockHeight ? 'height:' . $blockHeight . 'px;overflow: hidden;' : '' );

		$this->setFilterCss( '#' . $filterId . ' .wpfFilterWrapper {' . $blockStyle . '}' );

		$blockStyle = '';

		$proView = WooBeWoo_PF_Dispatcher::applyFilters( 'woobewoo_pf_get_pro_view', null );

		$this->setFilterExistsItems( $filtersOrder, $prodCatId, $querySettings, $settings );
		$useTitleAsSlug = $this->getFilterSetting( $settingsOriginal['settings'], 'use_title_as_slug', false );

		foreach ( $filtersOrder as $key => $filter ) {
			if ( empty( $filter['settings']['f_enable'] ) || true !== $filter['settings']['f_enable'] ) {
				continue;
			}
			$this->setUniqueBlockId( $key );
			$this->setLeerFilter( false );

			$filter                    = WooBeWoo_PF_Dispatcher::applyFilters( 'controlFilterSettings', $filter );
			$filter['blockAttributes'] = empty( $filter['blockAttributes'] ) ? '' : ' ' . $filter['blockAttributes'];
			if ( $useTitleAsSlug ) {
				$filter['blockAttributes'] .= ' data-title="' . esc_attr( $this->getFilterSetting( $filter['settings'], 'f_title', '' ) ) . '"';
			}

			$method = 'generate' . str_replace( 'wpf', '', $filter['id'] ) . 'FilterHtml';
			if ( 'wpfCategory' !== $filter['id'] ) {
				$settingsOriginal['page_taxonomies'] = $taxonomies;
				if ( $proView && method_exists( $proView, $method ) ) {
					$html .= $proView->{$method}( $filter, $settingsOriginal, $blockStyle, $key, $viewId );
				} elseif ( method_exists( $this, $method ) ) {
					$html .= $this->{$method}( $filter, $settingsOriginal, $blockStyle, $key );
				}
			} else {

				if ( ! $prodCatId && isset( $querySettings['product_category_id'] ) ) {
					$prodCatId = $querySettings['product_category_id'];
				}
				$html .= $this->{$method}( $filter, $settingsOriginal, $blockStyle, $prodCatId, $key );
			}
		}

		if ( ( 'bottom' === $buttonsPosition || 'both' === $buttonsPosition ) && ( $showFilteringButton || $showCleanButton ) ) {
			$html .= '<div class="wpfFilterButtons wpfFilterButtonsBottom">';

			if ( $showFilteringButton ) {
				$html .= '<button class="wpfFilterButton wpfButton">' . $filterButtonWord . '</button>';
			}
			if ( $showCleanButton ) {
				$html .= '<button class="wpfClearButton wpfButton">' . $clearButtonWord . '</button>';
			}
			$html .= '</div>';
		}
		if ( ! empty( $settings['styles']['button_block_float'] ) ) {
			$html .= '<div class="wpfClear"></div>';
		}

		if ( ! $showImmediately ) {
			if ( $proView && method_exists( $proView, 'generateLoaderLayoutHtml' ) ) {
				$html .= $proView->generateLoaderLayoutHtml( $options );
			} else {
				$this->setFilterCss( '#' . $filterId . ' .wpfLoaderLayout {position:absolute;top:0;bottom:0;left:0;right:0;background-color: rgba(255, 255, 255, 0.9);z-index: 999;}' );
				$this->setFilterCss( '#' . $filterId . ' .wpfLoaderLayout i {position:absolute;z-index:9;top:50%;left:50%;margin-top:-30px;margin-left:-30px;color:rgba(0,0,0,.9);}' );
				$html .= '<div class="wpfLoaderLayout"><i class="fa fa-spinner fa-pulse fa-3x fa-fw"></i></div>';
			}
		}

		// if loader enable on load
		if ( ! empty( $settingsOriginal['settings']['filter_loader_icon_onload_enable'] ) ) {
			$html .= $this->generateLoaderHtml( $filterId, $settingsOriginal );
		}
		// if loader enable on filtering
		if ( ! empty( $settingsOriginal['settings']['enable_overlay'] ) ) {
			$html .= $this->generateOverlayHtml( $settingsOriginal );
		}

		$html  = WooBeWoo_PF_Dispatcher::applyFilters( 'addHtmlAfterFilter', $html, $settings, $this->filter['id'] );
		$html .= '</div>';
		$html .= self::$filterExistsTermsJS;

		// Add nonce field.
		if ( $enableAjax ) {
			$html .= wp_nonce_field(
				'woobewoo_pf_filter_action',
				'woobewoo_pf_filter_nonce',
				true,
				false
			);
		}

		$custom_css = WooBeWoo_PF_Dispatcher::applyFilters(
			'woobewoo_pf_add_custom_css',
			self::$filtersCss,
			$settings,
			$filterId
		);
		// Backward compatibility: hook name used up to 3.4.4 (Pro <= 3.4.4 and custom code on `wpf_addCustomCss`).
		$custom_css = WooBeWoo_PF_Dispatcher::applyFilters(
			'addCustomCss',
			$custom_css,
			$settings,
			$filterId
		);
		// Keep the code intact (tags inside strings, `a < b`...), only prevent it from closing its own element.
		wp_add_inline_style(
			'woobewoo-pf-frontend-filters',
			preg_replace( '#</(style)#i', '<\/$1', (string) $custom_css )
		);

		$custom_js = WooBeWoo_PF_Dispatcher::applyFilters(
			'woobewoo_pf_add_custom_js',
			'',
			$settings,
			$filterId
		);
		wp_add_inline_script(
			'woobewoo-pf-frontend-filters',
			preg_replace( '#</(script)#i', '<\/$1', (string) $custom_js )
		);

		$this->resetFilterExistsTerms();

		if (
			wp_doing_ajax() &&
			isset( $_REQUEST['action'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'woobewoo_pf_draw_filter_ajax' === sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			return array(
				'html' => $html,
				'style' => $custom_css,
			);
		}

		return $html;
	}

	/**
	 * generateOverlayHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateOverlayHtml( $settings ) {
		$settings          = $this->getFilterSetting( $settings, 'settings', array() );
		$overlayBackground = $this->getFilterSetting( $settings, 'overlay_background', 'rgba(0,0,0,.5)' );

		$this->setFilterCss( '#wpfOverlay {background-color:' . $overlayBackground . '!important;}' );

		$html  = '';
		$html .= '<div id="wpfOverlay">';
		$html .= '<div id="wpfOverlayText">';

		if ( ! empty( $settings['enable_overlay_word'] ) && ! empty( $settings['overlay_word'] ) ) {
			$html .= $settings['overlay_word'];
		}
		if ( ! empty( $settings['enable_overlay_icon'] ) ) {
			$colorPreview = $this->getFilterSetting( $settings, 'filter_loader_icon_color', 'black' );
			$iconName     = $this->getFilterSetting( $settings, 'filter_loader_icon_name', 'default' );
			$iconNumber   = $this->getFilterSetting( $settings, 'filter_loader_icon_number', '0' );

			$iconName = apply_filters( 'woobewoo_pf_icon_name', 'default', $iconName );

			$html .= '<div class="wpfPreview">';
			if ( 'custom' === $iconName ) {
				$settings['is_overlay'] = true;
				$html                   = WooBeWoo_PF_Dispatcher::applyFilters( 'getCustomLoaderHtml', $html, $settings );

			} elseif ( 'default' === $iconName || 'spinner' === $iconName ) {
				$html .= '<div class="woobewoo-filter-loader spinner"></div>';
			} else {
				$this->setFilterCss( '#wpfOverlay .woobewoo-filter-loader {color: ' . $colorPreview . ';}' );
				$html .= '<div class="woobewoo-filter-loader la-' . $iconName . ' la-2x">';
				for ( $i = 1; $i <= $iconNumber; $i++ ) {
					$html .= '<div></div>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
		}
		$html .= '</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * generateIconCloseOpenTitleHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateIconCloseOpenTitleHtml( $filter, $filterSettings, $showTitle ) {
		if ( empty( $filter['settings'] ) ) {
			return '';
		}

		$hideFilterIcon = isset( $filterSettings['settings']['hide_filter_icon'] )
			? (int) $filterSettings['settings']['hide_filter_icon']
			: 1;
		if ( ! $hideFilterIcon ) {
			return '';
		}

		if ( WooBeWoo_PF_Utils::isMobile() && empty( $showTitle ) ) {
			$showTitle = $this->getFilterSetting( $filter['settings'], 'f_enable_title' );
		}

		if ( 'yes_open' === $showTitle ) {
			$iconClass = WooBeWoo_PF_Dispatcher::applyFilters( 'getIconHtml', 'fa-minus', 'title_icons', $filterSettings );
			// 4.2.0: class names only. A stored icon name with a quote left a stray </i> behind after wp_kses().
			$iconClass = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $iconClass ) ) ) );
			$icon      = '<i class="fa ' . $iconClass . ' wpfTitleToggle"></i>';
		} elseif ( 'yes_close' === $showTitle ) {
			$iconClass = WooBeWoo_PF_Dispatcher::applyFilters( 'getIconHtml', 'fa-plus', 'title_icons', $filterSettings );
			$iconClass = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $iconClass ) ) ) );
			$icon      = '<i class="fa ' . $iconClass . ' wpfTitleToggle"></i>';
		} else {
			$icon = '';
		}

		return $icon;
	}

	/**
	 * generateDescriptionHtml.
	 *
	 * @version 3.1.8
	 */
	public function generateDescriptionHtml( $filter ) {
		$description = $this->getFilterSetting( $filter['settings'], 'f_description', false );
		if ( $description ) {
			$html = '<div class="wfpDescription">' . $description . '</div>';
		} else {
			$html = '';
		}
		return $html;
	}

	public function generateBlockClearHtml( $filter, $filterSettings ) {
		$html = '';
		if ( $this->getFilterSetting( $filterSettings['settings'], 'show_clean_block', false ) ) {
			$clearWord = $this->getFilterSetting( $filterSettings['settings'], 'show_clean_block_word', false );
			$clearWord = $clearWord ? $clearWord : esc_attr__( 'clear', 'woo-product-filter' );
			$html      = ' <label class="wpfBlockClear">' . esc_html( $clearWord ) . '</label>';
		}
		return $html;
	}

	/**
	 * generateFilterHeaderHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateFilterHeaderHtml( $filter, $filterSettings, $noActive = true, $customFieldLabel = '' ) {

		$showTitle = $this->getFilterSetting( $filter['settings'], 'f_enable_title' . ( WooBeWoo_PF_Utils::isMobile() ? '_mobile' : '' ) );
		if ( ! $noActive && 'yes_close' === $showTitle ) {
			$showTitle = 'yes_open';
		}

		// deprecated fallback for previous settings
		if ( WooBeWoo_PF_Utils::isMobile() && empty( $showTitle ) ) {
			$showTitle =
				$this->getFilterSetting( $filter['settings'], 'f_enable_title' );
		}

		$showCustomTags = $this->getFilterSetting( $filter['settings'], 'f_custom_tags', false );
		$headerTag      = $this->getFilterSetting( $filter['settings'], 'f_custom_tags_settings[header]', 0 );
		$headerTag      = $headerTag && $showCustomTags ? WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getFilterTagsList()[ $headerTag ] : 'div';

		$titleMobileBreakpointData = $this->getMobileBreakpointOptionData( $filter, $filterSettings );
		if ( $titleMobileBreakpointData ) {
			$title = $this->getFilterSetting( $filter['settings'], 'f_title', false );
		} else {
			$title = 'no' == $showTitle ? false : $this->getFilterSetting( $filter['settings'], 'f_title', false );
		}

		$html = '';
		if ( $title ) {
			$icon  = $this->generateIconCloseOpenTitleHtml( $filter, $filterSettings, $showTitle );
			$html .= '<div class="wpfFilterTitle" ' . $titleMobileBreakpointData . '><' . $headerTag . ' class="wfpTitle';
			$html .= ( (int) $this->getFilterSetting( $filterSettings['settings'], 'hide_filter_icon', 0 ) ? ' wfpClickable' : '' );
			$html .= '">';
			if ( $customFieldLabel ) {
				$html .= esc_html( $customFieldLabel );
			} else {
				$html .= esc_html( $title );
			}
			$html .= '</' . $headerTag . '>';
			$html .= $icon;
		}
		$html .= $this->generateBlockClearHtml( $filter, $filterSettings );

		if ( $title ) {
			$html .= '</div>';
		}

		$html .= '<div class="wpfFilterContent' . ( 'yes_close' == $showTitle ? ' wpfBlockAnimated wpfHide' : '' ) . '"';
		$html .= '>';

		return $html;
	}

	public function getMobileBreakpointOptionData( $filter, $filterSettings ) {
		$titleMobileBreakpointData = '';

		$mobileBreakpointWidth = $this->getMobileBreakpointValue( $filterSettings['settings'] );
		if ( $mobileBreakpointWidth ) {
			$showTitleDesctop =
				$this->getFilterSetting(
					$filter['settings'],
					'f_enable_title',
					'no'
				);
			$showTitleMobile  =
				$this->getFilterSetting(
					$filter['settings'],
					'f_enable_title_mobile',
					'no'
				);

			if ( 'no' != $showTitleDesctop || 'no' != $showTitleMobile ) {
				$titleMobileBreakpointData =
					' data-show-on-mobile="' . esc_html( $showTitleMobile )
					. '" data-show-on-desctop="' . esc_html( $showTitleDesctop ) . '" ';
			}
		}

		return $titleMobileBreakpointData;
	}

	/**
	 * generatePriceFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generatePriceFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		// Find min and max price in current result set.

		$prices = self::$filterExistsPrices;

		$settings   = $this->getFilterSetting( $filter, 'settings', array() );
		$filterName = 'wpf_min_price,wpf_max_price,tax';

		$settings['minPrice'] = '0' === $prices->wpfMinPrice ? '0.01' : $prices->wpfMinPrice;
		$settings['maxPrice'] = $prices->wpfMaxPrice;
		$noActive             = ( WooBeWoo_PF_Req::getVar( 'wpf_min_price', 'all', -1 ) >= 0 && WooBeWoo_PF_Req::getVar( 'wpf_max_price', 'all', -1 ) >= 0 ) ? '' : 'wpfNotActive';

		$html =
			'<div class="wpfFilterWrapper ' . $noActive . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, '' ) .

				' data-price-skin="default' .
				'" data-minvalue="' . $prices->wpfMinPrice .
				'" data-maxvalue="' . $prices->wpfMaxPrice .
				( ( isset( $prices->tax ) ) ? '" data-tax="' . $prices->tax : '' ) .
				'"' . $filter['blockAttributes'] .
			'>' .

			'<div class="wpfVisibleBufferMin wpfVisibilityHidden"></div>' .
			'<div class="wpfVisibleBufferMax wpfVisibilityHidden"></div>' .

			$this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive ) .
			$this->generateDescriptionHtml( $filter ) .
			'<div id="wpfSliderRange" class="wpfPriceFilterRange"></div>' .
			$this->generatePriceInputsHtml( $settings ) .
			'</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * generatePriceInputsHtml.
	 *
	 * @version 3.4.0
	 */
	public function generatePriceInputsHtml( $settings ) {
		$dataStep = 1;

		if ( class_exists( 'frameWcu' ) ) {
			$currencySwitcher = frameWcu::_()->getModule( 'currency' );
			if ( isset( $currencySwitcher ) ) {
				$currentCurrency    = $currencySwitcher->getCurrentCurrency();
				$cryptoCurrencyList = $currencySwitcher->getCryptoCurrencyList();
				if ( array_key_exists( $currentCurrency, $cryptoCurrencyList ) ) {
					$dataStep = 0.001;
				}
			}
		}
		if ( ! isset( $settings['minValue'] ) || is_null( $settings['minValue'] ) ) {
			$settings['minValue'] = $settings['minPrice'];
		}
		if ( ! isset( $settings['maxValue'] ) || is_null( $settings['maxValue'] ) || -1 === $settings['maxValue'] ) {
			$settings['maxValue'] = $settings['maxPrice'];
		}

		$dec = $this->getFilterSetting( $settings, 'decimal', 0, true );
		$settings = WooBeWoo_PF_Dispatcher::applyFilters( 'checkPriceArgs', $settings );

		if ( $this->getFilterSetting( $settings, 'f_currency_show_as', '' ) === 'symbol' ) {
			$currencyShowAs = get_woocommerce_currency_symbol();
		} else {
			$currencyShowAs = get_woocommerce_currency();
		}

		if ( $this->getFilterSetting( $settings, 'f_currency_position', '' ) === 'before' ) {
			$currencySymbolBefore = '<span class="wpfCurrencySymbol">' . $currencyShowAs . '</span>';
			$currencySymbolAfter  = '';
		} else {
			$currencySymbolAfter  = '<span class="wpfCurrencySymbol">' . $currencyShowAs . '</span>';
			$currencySymbolBefore = '';
		}

		if ( ! empty( $settings['f_price_tooltip_show_as'] ) ) {
			$priceTooltip['class']    = 'wpfPriceTooltipShowAsText';
			$priceTooltip['readonly'] = 'readonly';
		}

		$priceTooltip['class']    = isset( $priceTooltip['class'] ) ? $priceTooltip['class'] : '';
		$priceTooltip['readonly'] = isset( $priceTooltip['readonly'] ) ? $priceTooltip['readonly'] : '';
		$hideInputs               = ( $this->getFilterSetting( $settings, 'f_show_inputs' ) ? '' : ' wpfHidden' );

		return '<div class="wpfPriceInputs' . $hideInputs . '">' .
				$currencySymbolBefore .
				'<label class="wpfSrOnly" for="wpfMinPrice">' . esc_html__( 'Minimum Price', 'woo-product-filter' ) . '</label>' .
				'<input ' .
					$priceTooltip['readonly'] .
					' type="number' .
					'" min="' . $settings['minPrice'] .
					'" max="' . ( $settings['maxPrice'] - 1 ) .
					'" id="wpfMinPrice' .
					'" class="wpfPriceRangeField ' . $priceTooltip['class'] .
					'" value="' . number_format( $settings['minValue'], $dec, '.', '' ) .
				'" />' .
				'<span class="wpfFilterDelimeter"> - </span>' .

				'<label class="wpfSrOnly" for="wpfMaxPrice">' . esc_html__( 'Maximum Price', 'woo-product-filter' ) . '</label>' .
				'<input ' .
					$priceTooltip['readonly'] .
					' type="number" ' .
					' min="' . $settings['minPrice'] .
					'" max="' . $settings['maxPrice'] .
					'" id="wpfMaxPrice"' .
					' class="wpfPriceRangeField ' . $priceTooltip['class'] .
					'" value="' . number_format( $settings['maxValue'], $dec, '.', '' ) .
				'" /> ' .
				'<input ' . $priceTooltip['readonly'] . ' type="hidden" id="wpfDataStep" value="' . $dataStep . '" />' .
				$currencySymbolAfter .
			'</div>';
	}

	public function getFilterLayout( $settings, $options, $isVertical = true, $cnt = 1 ) {
		$addClass = '';
		if ( isset( $settings['f_layout'] ) ) {
			$isVertical = $this->getFilterSetting( $settings, 'f_layout', 'ver' ) == 'ver';
			if ( $isVertical ) {
				$cnt = $this->getFilterSetting( $settings, 'f_ver_columns', 1, true );
			}
		} elseif ( $isVertical ) {
			if ( $this->getFilterSetting( $options['settings'], 'display_items_in_a_row', false ) ) {
				$cnt = $this->getFilterSetting( $options['settings'], 'display_cols_in_a_row', 1, true );
			}
		}
		if ( $isVertical ) {
			if ( $cnt > 1 ) {
				$addClass = ' wpfFilterLayoutVer';
			}
		} else {
			$addClass = ' wpfFilterLayoutHor';
		}

		return array(
			'is_ver' => $isVertical,
			'cnt'    => $cnt,
			'class'  => $addClass,
		);
	}

	/**
	 * generatePriceRangeFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generatePriceRangeFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$settings  = $this->getFilterSetting( $filter, 'settings', array() );
		$layout    = $this->getFilterLayout( $settings, $filterSettings );
		$type      = $this->getFilterSetting( $settings, 'f_frontend_type', 'list' );
		$underOver = $this->getFilterSetting( $settings, 'f_under_over', false );

		$defaultRange = '';
		$module       = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' );

		if ( $filter['settings']['f_range_by_hands'] ) {
			$ranges  = array_chunk( explode( ',', $this->getFilterSetting( $settings, 'f_range_by_hands_values', '' ) ), 2 );
			$htmlOpt = $this->generatePriceRangeOptionsHtml( $filter, $ranges, $layout );
			$default = explode( ',', $this->getFilterSetting( $settings, 'f_range_by_hands_default', '' ) );
			if ( count( $default ) == 2 && ( 'i' != $default[0] || 'i' != $default[1] ) ) {
				$defaultRange = ' data-default="' . ( 'i' == $default[0] ? '' : $module->getCurrencyPrice( $default[0] ) ) . ',' . ( 'i' == $default[1] ? '' : $module->getCurrencyPrice( $default[1] ) ) . '"';
			}
		} elseif ( $filter['settings']['f_range_automatic'] ) {
			$prices = self::$filterExistsPrices;

			$minPrice = '0' === $prices->wpfMinPrice && ! $underOver ? '0.01' : $prices->wpfMinPrice;
			$maxPrice = $prices->wpfMaxPrice;
			$step     = ! empty( $filter['settings']['f_step'] ) ? $filter['settings']['f_step'] : 50;

			$priceRange    = $maxPrice - $minPrice;
			$countElements = ceil( $priceRange / $step );
			if ( $countElements > 100 ) {
				$step          = ceil( $priceRange / 1000 ) * 10;
				$countElements = ceil( $priceRange / $step );
			}
			if ( 1 == $countElements ) {
				$ranges[0] = array( ( $underOver ? 'i' : $minPrice ), $maxPrice );
			} else {
				$ranges       = array();
				$priceTempOld = 0;
				for ( $i = 0; $i < $countElements; $i++ ) {
					if ( 0 === $i ) {
						$priceTemp    = $minPrice + $step;
						$ranges[ $i ] = array( ( $underOver ? 'i' : $minPrice ), $priceTemp - 0.01 );
						$priceTempOld = $priceTemp;
					} elseif ( ( $priceTempOld + $step ) < $maxPrice ) {
						$priceTemp    = $priceTempOld + $step;
						$ranges[ $i ] = array( $priceTempOld, $priceTemp - 0.01 );
						$priceTempOld = $priceTemp;
					} else {
						$ranges[ $i ] = array( $priceTempOld, ( $underOver ? 'i' : $maxPrice ) );
					}
				}
			}
			$htmlOpt = $this->generatePriceRangeOptionsHtml( $filter, $ranges, $layout );
		}
		if ( ! $htmlOpt ) {
			$htmlOpt = esc_html__( 'Price range filter is empty. Please setup filter correctly.', 'woo-product-filter' );
		}
		$noActive = WooBeWoo_PF_Req::getVar( 'wpf_min_price' ) && WooBeWoo_PF_Req::getVar( 'wpf_max_price' ) ? '' : 'wpfNotActive';

		$html =
			'<div class="wpfFilterWrapper ' . $noActive . ( empty( $defaultRange ) ? '' : ' wpfPreselected' ) . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, 'wpf_min_price,wpf_max_price,tax', $filter['settings']['f_frontend_type'] ) .

				' data-radio="' . ( 'list' == $type ? '1' : '0' ) . '"' .
				$defaultRange .
			( ( isset( $prices->tax ) ) ? ' data-tax="' . $prices->tax . '"' : '' ) .
				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		$html .= '<div class="wpfCheckboxHier">';
		if ( 'list' === $type ) {
			$maxHeight = $this->getFilterSetting( $settings, 'f_max_height', 0, true );
			if ( $maxHeight > 0 ) {
				$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterVerScroll {max-height:' . $maxHeight . 'px;}' );
			}
			$html .= '<ul class="wpfFilterVerScroll' . $layout['class'] . '">';
		}
		$html .= $htmlOpt;
		if ( 'list' === $type ) {
			$html .= '</ul>';
		}
		$html .= '</div>'; // end wpfCheckboxHier
		$html .= '</div>'; // end wpfFilterContent
		$html .= '</div>'; // end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateSortByFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateSortByFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$optionsAll = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'SortBy' );
		$settings   = $this->getFilterSetting( $filter, 'settings', array() );
		foreach ( $optionsAll as $key => $value ) {
			$optionsAll[ $key ] = $this->getFilterSetting( $settings, 'f_option_labels[' . $key . ']', $value );
		}
		$options = $this->getFilterSetting( $settings, 'f_options[]', false );
		$options = explode( ',', $options );

		if ( WooBeWoo_PF_Req::getVar( 'orderby' ) ) {
			$optionsSelected = WooBeWoo_PF_Req::getVar( 'orderby' );
		} else {
			$optionsSelected = $this->getFilterUrlData( 'pr_sortby' );
		}

		$frontendTypes                         = array( 'dropdown', 'radio' );
		$type                                  = $this->getFilterSetting( $settings, 'f_frontend_type', 'dropdown', false, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$filter['settings']['f_frontend_type'] = $type;

		$productSortBy  = array();
		$sortBySelected = array( $optionsSelected );
		$obj            = new stdClass();

		foreach ( $options as $key => $option ) {
			if ( ! empty( $option ) ) {
				$obj->term_id    = $option;
				$obj->slug       = 'default' == $option ? '' : $option;
				$obj->name       = $optionsAll[ $option ];
				$productSortBy[] = clone $obj;
			}
		}

		$noActive = $optionsSelected ? '' : 'wpfNotActive';

		$html =
			'<div class="wpfFilterWrapper ' . $noActive . '"' .
				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, 'orderby', '' ) .
				' data-radio="' . ( 'radio' === $type ? '1' : '0' ) . '"' .
				' data-display-type="' . $type . '"' .
				' data-first-instock="' . ( $this->getFilterSetting( $settings, 'f_first_instock', false ) ? 1 : 0 ) . '"' .
				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );

		$perPage     = '';
		$perPageLeft = false;
		if ( $this->getFilterSetting( $settings, 'f_show_per_page', false ) ) {
			$perPageList = explode( ',', $this->getFilterSetting( $settings, 'f_per_page_list', '48,24,12' ) );
			$perPageLeft = $this->getFilterSetting( $settings, 'f_per_page_position', 'left' ) == 'left';
			$perPage     = '<select class="wpfPerPageDD">';
			if ( WooBeWoo_PF_Req::getVar( 'wpf_count' ) ) {
				$countSelected = WooBeWoo_PF_Req::getVar( 'wpf_count' );
			} else {
				$countSelected = empty( $perPageList ) ? 0 : $perPageList[0];
			}

			foreach ( $perPageList as $l ) {
				$n = (int) trim( $l );
				if ( ! empty( $n ) ) {
					$perPage .= '<option value="' . $n . '"' . ( $n == $countSelected ? ' selected' : '' ) . '>' . $n . '</option>';
				}
			}
			$perPage .= '</select>';
			$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterContent {display:flex}' );
			$this->setFilterCss( '#' . self::$blockId . ' .wpfPerPageDD {margin-' . ( $perPageLeft ? 'right' : 'left' ) . ': 2px;}' );
		}

		self::$leer = true;
		$htmlOpt    = $this->generateTaxonomyOptionsHtml( $productSortBy, $sortBySelected, $filter );
		switch ( $type ) {
			case 'radio':
				$html .= '<ul class="wpfFilterVerScroll">' . $htmlOpt . '</ul>';
				break;
			case 'dropdown':
				$html .= (
					( $perPageLeft ? $perPage : '' ) .
					'<label class="wpfSrOnly" for="wpfSortProducts">' .
						esc_html__( 'Sort Products', 'woo-product-filter' ) .
					'</label>' .
					'<select id="wpfSortProducts">' .
						$htmlOpt .
					'</select>' .
					( $perPageLeft ? '' : $perPage )
				);
				break;
			case 'mul_dropdown':
				$settings['f_single_select']              = true;
				$settings['f_hide_checkboxes']            = true;
				$settings['f_dropdown_first_option_text'] = $productSortBy[0]->name;
				$html                                    .= $this->getMultiSelectHtml( $htmlOpt, $settings );
				break;
		}
		$html .= '</div>'; // end wpfFilterContent
		$html .= '</div>'; // end wpfFilterWrapper

		return $html;
	}

	public function notChangeCategoryCount( $tax ) {
		if ( is_array( $tax ) ) {
			foreach ( $tax as $key => $value ) {
				if ( 'product_cat' == $value ) {
					unset( $tax[ $key ] );
					break;
				}
			}
		}
		return $tax;
	}

	/**
	 * getExcludeTerms.
	 *
	 * @version 3.1.7
	 * @since   3.1.7
	 */
	private function getExcludeTerms( $settings ) {
		if ( ! empty( $settings['f_exclude_terms[]'] ) ) {
			return $settings['f_exclude_terms[]'];
		}
		if ( ! empty( $settings['f_exclude_terms'] ) ) {
			return $settings['f_exclude_terms'];
		}
		return false;
	}

	/**
	 * generateCategoryFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateCategoryFilterHtml( $filter, $filterSettings, $blockStyle, $prodCatId = false, $key = 1, $viewId = '' ) {
		$settings                = $this->getFilterSetting( $filter, 'settings', array() );
		$labels                  = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'Category' );
		$hidden_categories       = isset( $settings['f_hidden_categories'] ) ? $settings['f_hidden_categories'] : false;
		$includeCategoryId       = ( ! empty( $settings['f_mlist[]'] ) ) ? explode( ',', $settings['f_mlist[]'] ) : false;
		$includeCategoryChildren = $this->getFilterSetting( $settings, 'f_mlist_with_children', false );
		$excludeIds              = $this->getExcludeTerms( $settings );
		$frontendTypes           = array( 'list', 'dropdown' );
		$type                    = $hidden_categories ? 'list' : $this->getFilterSetting( $settings, 'f_frontend_type', 'list', false, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$isHierarchical          = ! empty( $settings['f_show_hierarchical'] );
		$hideChild               = ! empty( $settings['f_hide_taxonomy'] );
		$isExtendParentFiltering = ! empty( $settings['f_extend_parent_filtering'] );
		$isIncludeChildren       = $this->findTaxonomyIncludeChildrenStatus( $hideChild, $isExtendParentFiltering, $type );
		$hideEmpty               = $this->getFilterSetting( $settings, 'f_hide_empty', false );
		$hideEmptyActive         = $hideEmpty && $this->getFilterSetting( $settings, 'f_hide_empty_active', false );
		$useSlugs                = $this->getFilterSetting( $filterSettings['settings'], 'use_category_slug', false );
		$allProductsFiltering    = $this->getFilterSetting( $filterSettings['settings'], 'all_products_filtering', false );

		$taxonomy = 'product_cat';
		if ( ! empty( $includeCategoryId ) && $includeCategoryChildren ) {
			$includeCategoryId = $this->getChildrenOfIncludedCategories( $taxonomy, $includeCategoryId );
		}

		$args = array(
			'parent'     => 0,
			'hide_empty' => $hideEmpty,
			'include'    => $includeCategoryId,
		);

		$isCustomOrder  = $includeCategoryId && ! empty( $settings['f_order_custom'] );
		$order          = ! $isCustomOrder && ! empty( $settings['f_sort_by'] ) ? $settings['f_sort_by'] : 'default';
		$isDefaultOrder = ( 'default' === $order );

		if ( $isCustomOrder || ! $isDefaultOrder ) {
			$args = array_merge(
				$args,
				array(
					'orderby'         => ( $isCustomOrder ? 'include' : 'name' ),
					'order'           => ( $isDefaultOrder ? 'asc' : $order ),
					'sort_as_numbers' => ( $isDefaultOrder ? false : $this->getFilterSetting( $settings, 'f_sort_as_numbers', false ) ),
				)
			);
		}

		if ( $hideChild ) {
			$args['only_parent'] = $hideChild;
		}
		$showAllCats = $this->getFilterSetting( $settings, 'f_show_all_categories', false );

		list($showedTerms, $countsTerms, $showFilter, $allTerms) = $this->getShowedTerms( $taxonomy, $showAllCats );

		if ( $this->getFilterSetting( $settings, 'f_show_count', false ) && ! $this->getFilterSetting( $settings, 'f_show_count_parent_with_children', false ) ) {
			add_filter( 'woocommerce_change_term_counts', array( $this, 'notChangeCategoryCount' ) );
		}

		$onlyNeeded = false;
		if ( empty( $includeCategoryId ) && ! $allProductsFiltering && ! empty( $allTerms ) && empty( $args['only_parent'] ) ) {
			$args['include'] = $allTerms;
			$onlyNeeded      = true;
		}
		$productCategory = $this->getTaxonomyHierarchy( $taxonomy, $args );

		if ( ! empty( $args['only_parent'] ) ) {
			foreach ( $productCategory as $id => $cat ) {
				if ( ! empty( $cat->children ) ) {
					$productCategory[ $id ]->children = array();
				}
			}
		}
		remove_filter( 'woocommerce_change_term_counts', array( $this, 'notChangeCategoryCount' ) );

		if ( ! $productCategory ) {
			return '';
		}
		if ( ( $includeCategoryId || $onlyNeeded ) && $isHierarchical ) {
			$productCategory = $this->getCustomHierarchicalCategories( $productCategory );
		}

		$filter['settings']['f_frontend_type'] = $type;
		$isMulti                               = ( 'multi' == $type || 'mul_dropdown' == $type );

		$defFilterName = $this->getFilterSetting( $filter, 'name', 'wpf_filter_cat' );
		$filterName    = 'wpf_filter_cat';
		if ( ! $isIncludeChildren ) {
			$filterName .= '_list';
		}
		$filterName    .= '_' . $key;
		$defFilterName .= '_' . $key;

		if ( $useSlugs ) {
			$filterName .= 's';
		}

		$defSelected = $this->getFilterUrlData( $filterName, $defFilterName );
		$catSelected = $defSelected;
		if ( $catSelected ) {
			if ( $catSelected == $this->getFilterSetting( $settings, 'f_select_default_id' ) ) {
				$filter['is_ids'] = true;
			} elseif ( $useSlugs ) {
				$filter['is_slugs'] = true;
			}
			$ids = explode( '|', $catSelected );
			if ( count( $ids ) <= 1 ) {
				$ids = explode( ',', $catSelected );
			}
			$catSelected = $ids;
		} elseif ( $hidden_categories && $includeCategoryId ) {
			$catSelected      = $includeCategoryId;
			$filter['is_ids'] = true;
		} else {
			$catSelected = array();
		}

		$currentCategoryId = 0;
		if ( $this->getFilterSetting( $settings, 'f_hide_page_category', false ) ) {
			$path     = wp_parse_url( WooBeWoo_PF_Req::getVar( 'REQUEST_URI', 'server' ), PHP_URL_PATH );
			$parts    = explode( '/', $path );
			$slug     = $parts[ count( $parts ) - 1 ];
			$category = get_term_by( 'slug', $slug, 'product_cat' );
			if ( $category ) {
				$currentCategoryId = $category->term_id;
			}
		}

		$setCurCat = false;
		if ( $prodCatId && $this->getFilterSetting( $settings, 'f_set_page_category', false ) ) {
			$isEmpty       = empty( $catSelected );
			$catSelected[] = $prodCatId;
			if ( $this->getFilterSetting( $settings, 'f_set_parent_page_category', false ) ) {
				$catSelected = array_merge( $catSelected, get_ancestors( $prodCatId, 'product_cat' ) );
			}
			if ( $isEmpty && $includeCategoryId ) {
				foreach ( $catSelected as $cat ) {
					if ( in_array( $cat, $includeCategoryId ) ) {
						$setCurCat = true;
						break;
					}
				}
			} else {
				$setCurCat = true;
			}
		} elseif ( is_product() && $this->getFilterSetting( $settings, 'f_set_product_category', false ) ) {
			global $product;
			if ( $product ) {
				$terms = get_the_terms( $product->get_id(), 'product_cat' );
				if ( $terms ) {
					$prodCategories = array();
					$isOne          = ( 'multi' !== $type );
					foreach ( $terms as $term ) {
						$prodCategories[] = $term->term_id;
						if ( $isOne ) {
							break;
						}
					}
					if ( ! empty( $prodCategories ) ) {
						$catSelected = array_merge( $catSelected, $prodCategories );
						$setCurCat   = true;
					}
				}
			}
		}

		$layout      = $this->getFilterLayout( $settings, $filterSettings );
		$inLineClass = $layout['class'];

		$htmlOpt = '';

		if ( $defSelected && ! $hideEmptyActive && ! $hideEmpty ) {
			$showedTerms = $allTerms;
			$showFilter  = true;
		}

		if ( in_array( $type, $frontendTypes ) || $isMulti ) {
			self::$leer = true;

			$htmlOpt = $this->generateTaxonomyOptionsHtml( $productCategory, $catSelected, $filter, $excludeIds, '', $layout, $includeCategoryId, $showedTerms, $countsTerms, 0, $currentCategoryId );
			if ( 'list' === $type || 'multi' === $type ) {
				$maxHeight = $this->getFilterSetting( $settings, 'f_max_height', 0, true );
				if ( $maxHeight > 0 ) {
					$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterVerScroll {max-height:' . $maxHeight . 'px;}' );
				}
				$htmlOpt = '<ul class="wpfFilterVerScroll' . $inLineClass . '">' . $htmlOpt . '</ul>';
			} elseif ( 'dropdown' === $type ) {
				$htmlOpt = '<select aria-label="' . esc_html( $this->getRealDropdownLabel( $settings, __( 'Product Categories', 'woo-product-filter' ) ) ) . '"><option value="" data-slug="">' . esc_html( $this->getFilterSetting( $settings, 'f_dropdown_first_option_text', __( 'Select all', 'woo-product-filter' ) ) ) . '</option>' . $htmlOpt . '</select>';
			} elseif ( 'mul_dropdown' === $type ) {
				$htmlOpt = $this->getMultiSelectHtml( $htmlOpt, $settings );
			}
		} else {
			$htmlOpt = WooBeWoo_PF_Dispatcher::applyFilters(
				'getTaxonomyOptionsHtml',
				$htmlOpt,
				array(
					'type'     => $type,
					'settings' => $filter,
					'terms'    => $productCategory,
					'selected' => $catSelected,
					'showed'   => $showedTerms,
					'counts'   => $countsTerms,
					'excludes' => $excludeIds,
					'includes' => $includeCategoryId,
					'display'  => $layout,
					'class'    => $inLineClass,
				)
			);
		}

		$noActive    = $defSelected || $setCurCat ? '' : 'wpfNotActive';
		$noActive    = $hidden_categories ? 'wpfHidden' : $noActive;
		$preselected = $hidden_categories ? ' wpfPreselected' : '';

		$blockStyle = ( ! $showFilter || ( ! $showAllCats && self::$isLeerFilter ) ? 'display:none;' : '' ) . $blockStyle;
		if ( ! empty( $blockStyle ) ) {
			$this->setFilterCss( '#' . self::$blockId . ' {' . $blockStyle . '}' );
		}

		$logic     = $this->getFilterSetting( $settings, 'f_multi_logic', 'or' );
		$notIds    = '';
		$notValues = '';
		if ( $hidden_categories ) {
			if ( ! $includeCategoryId && $excludeIds ) {
				$logic     = 'not';
				$notValues = '" data-not-ids="' . esc_attr( $excludeIds );
			}
		}

		$showCount    = $this->getFilterSetting( $settings, 'f_show_count', false ) ? ' wpfShowCount' : '';
		$hierarchical = $isHierarchical ? 'true' : 'false';

		$html =
			'<div class="wpfFilterWrapper ' . $noActive . $showCount . $preselected . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $type ) .

				' data-radio="' . ( 'list' === $type ? '1' : '0' ) .
				'" data-query-logic="' . $logic . $notValues .
				'" data-logic-hierarchical="' . $this->getFilterSetting( $settings, 'f_multi_logic_hierarchical', 'any' ) .
				'" data-query-children="' . ( $isIncludeChildren ? '1' : '0' ) .
				'" data-show-hierarchical="' . $hierarchical .
				'" data-taxonomy="product_cat' .
				'" data-hide-active="' . ( $hideEmptyActive ? '1' : '0' ) .
				'" data-show-all="' . ( (int) $showAllCats ) .
				'" data-use-slugs="' . ( $useSlugs ? '1' : '0' ) . '"' .

				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		if ( 'list' === $type && $this->getFilterSetting( $settings, 'f_show_search_input', false ) ) {
			$html .= '<div class="wpfSearchWrapper"><input class="wpfSearchFieldsFilter passiveFilter" type="text" placeholder="' . esc_html( $this->getFilterSetting( $settings, 'f_search_label', $labels['search'] ) ) . '"' .
				( $this->getFilterSetting( $settings, 'f_unfolding_by_search', false ) ? ' data-unfolding="1"' : '' ) .
				( $this->getFilterSetting( $settings, 'f_collapse_by_delete', false ) ? ' data-collapse-search="1"' : '' ) . '></div>';
		}
		$html .= '<div class="wpfCheckboxHier">';
		$html .= $htmlOpt;
		$html .= '</div>';// end wpfCheckboxHier
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	public function getCustomHierarchicalCategories( $productCategory ) {
		$moveCat = array();
		foreach ( $productCategory as $id => $cat ) {
			$parentId = $cat->parent;
			if ( 0 != $parentId ) {
				if ( isset( $productCategory[ $parentId ] ) ) {
					$moveCat[ $id ] = $parentId;
				}
			}
		}
		while ( count( $moveCat ) > 0 ) {
			reset( $moveCat );
			$id = key( $moveCat );
			do {
				$found = array_search( $id, $moveCat );
				if ( $found ) {
					$id = $found;
				}
			} while ( $found );

			$parentId = $moveCat[ $id ];
			$parent   = $productCategory[ $parentId ];
			if ( property_exists( $parent, 'children' ) && is_array( $parent->children ) ) {
				if ( ! isset( $parent->children[ $id ] ) ) {
					$parent->children[ $id ] = $productCategory[ $id ];
				}
			} else {
				$parent->children = array( $id => $productCategory[ $id ] );
			}
			$productCategory[ $parentId ] = $parent;
			unset( $productCategory[ $id ], $moveCat[ $id ] );
		}
		return $productCategory;
	}

	/**
	 * Generate custom taxonomy filter for a specific plugin.
	 *
	 * @version 3.4.0
	 *
	 * @link https://wordpress.org/plugins/perfect-woocommerce-brands/
	 *
	 * @param array  $filter
	 * @param array  $filterSettingss
	 * @param string $blockStyles
	 * @param int    $keys
	 * @param int    $viewIds
	 *
	 * @return string
	 */
	public function generatePerfectBrandFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$settings             = $this->getFilterSetting( $filter, 'settings', array() );
		$labels               = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'PerfectBrand' );
		$hiddenBrands         = $this->getFilterSetting( $settings, 'f_hidden_brands', false );
		$includeBrandId       = ( ! empty( $settings['f_mlist[]'] ) ) ? explode( ',', $settings['f_mlist[]'] ) : false;
		$includeBrandChildren = $this->getFilterSetting( $settings, 'f_mlist_with_children', false );
		$isHierarchical       = $this->getFilterSetting( $settings, 'f_show_hierarchical', false );
		$frontendTypes        = array( 'list', 'dropdown', 'mul_dropdown' );
		$type                 = $hiddenBrands ? 'list' : $this->getFilterSetting( $settings, 'f_frontend_type', 'list', false, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$excludeIds           = $this->getExcludeTerms( $settings );
		$hideChild            = ! empty( $settings['f_hide_taxonomy'] );
		$isIncludeChildren    = $this->findTaxonomyIncludeChildrenStatus( $hideChild, false, $type );
		$hideEmpty            = $this->getFilterSetting( $settings, 'f_hide_empty', false );
		$hideEmptyActive      = $hideEmpty && $this->getFilterSetting( $settings, 'f_hide_empty_active', false );
		$allProductsFiltering = $this->getFilterSetting( $filterSettings['settings'], 'all_products_filtering', false );

		$taxonomy = 'pwb-brand';
		if ( ! empty( $includeBrandId ) && $includeBrandChildren ) {
			$includeBrandId = $this->getChildrenOfIncludedCategories( $taxonomy, $includeBrandId );
		}
		$args = array(
			'parent'     => 0,
			'hide_empty' => $hideEmpty,
			'include'    => $includeBrandId,
		);

		$isCustomOrder  = $includeBrandId && ! empty( $settings['f_order_custom'] );
		$order          = ! $isCustomOrder && ! empty( $settings['f_sort_by'] ) ? $settings['f_sort_by'] : 'default';
		$isDefaultOrder = ( 'default' === $order );

		if ( $isCustomOrder || ! $isDefaultOrder ) {
			$args = array_merge(
				$args,
				array(
					'orderby'         => ( $isCustomOrder ? 'include' : 'name' ),
					'order'           => ( $isDefaultOrder ? 'asc' : $order ),
					'sort_as_numbers' => ( $isDefaultOrder ? false : $this->getFilterSetting( $settings, 'f_sort_as_numbers', false ) ),
				)
			);
		}

		if ( $hideChild ) {
			$args['only_parent'] = $hideChild;
		}
		$showAllBrands = $this->getFilterSetting( $settings, 'f_show_all_brands', false );

		list($showedTerms, $countsTerms, $showFilter, $allTerms) = $this->getShowedTerms( $taxonomy, $showAllBrands );

		$onlyNeeded = false;
		if ( ! $allProductsFiltering && ! empty( $allTerms ) ) {
			$args['include'] = empty( $includeBrandId ) ? $allTerms : array_intersect( $allTerms, $includeBrandId );
			$onlyNeeded      = true;
		}

		$productBrand = $this->getTaxonomyHierarchy( $taxonomy, $args );
		if ( ! $productBrand ) {
			return '';
		}
		if ( ( $includeBrandId || $onlyNeeded ) && $isHierarchical ) {
			$productBrand = $this->getCustomHierarchicalCategories( $productBrand );
		}

		$filter['settings']['f_frontend_type'] = $type;

		$isMulti = ( 'multi' == $type );

		$filterName = 'wpf_filter_pwb';
		if ( ! $isIncludeChildren ) {
			$filterName .= '_list';
		}
		$filterName .= '_' . $key;

		$defSelected   = $this->getFilterUrlData( $filterName );
		$brandSelected = $defSelected;
		if ( $brandSelected ) {
			if ( $brandSelected == $this->getFilterSetting( $settings, 'f_select_default_id' ) ) {
				$filter['is_ids'] = true;
			}
			$ids = explode( '|', $brandSelected );
			if ( count( $ids ) <= 1 ) {
				$ids = explode( ',', $brandSelected );
			}
			$brandSelected = $ids;
		} elseif ( $hiddenBrands && $includeBrandId ) {
			$brandSelected    = $includeBrandId;
			$filter['is_ids'] = true;
		}

		$layout      = $this->getFilterLayout( $settings, $filterSettings );
		$inLineClass = $layout['class'];

		$logic     = $this->getFilterSetting( $settings, 'f_query_logic', 'or', false, array( 'or', 'and' ) );
		$notIds    = '';
		$notValues = '';
		if ( $hiddenBrands ) {
			if ( ! $includeBrandId && $excludeIds ) {
				$logic     = 'not';
				$notValues = '" data-not-ids="' . esc_attr( $excludeIds );
			}
		}

		$htmlOpt = '';
		if ( $defSelected && ! $hideEmptyActive ) {
			$showedTerms = $allTerms;
			$showFilter  = true;
		}

		if ( in_array( $type, $frontendTypes ) || $isMulti ) {
			self::$leer = true;
			$htmlOpt    = $this->generateTaxonomyOptionsHtml( $productBrand, $brandSelected, $filter, $excludeIds, '', $layout, $includeBrandId, $showedTerms, $countsTerms );
			if ( 'list' === $type || 'multi' === $type ) {
				$maxHeight = $this->getFilterSetting( $settings, 'f_max_height', 0, true );
				if ( $maxHeight > 0 ) {
					$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterVerScroll {max-height:' . $maxHeight . 'px;}' );
				}
				$htmlOpt = '<ul class="wpfFilterVerScroll' . $inLineClass . '">' . $htmlOpt . '</ul>';

			} elseif ( 'dropdown' === $type ) {
				$htmlOpt =
					'<select><option value="" data-slug="">' .
					esc_html( $this->getFilterSetting( $settings, 'f_dropdown_first_option_text', __( 'Select all', 'woo-product-filter' ) ) ) .
					'</option>' . $htmlOpt . '</select>';
			} elseif ( 'mul_dropdown' === $type ) {
				$htmlOpt = $this->getMultiSelectHtml( $htmlOpt, $settings );
			}
		} else {
			$htmlOpt = WooBeWoo_PF_Dispatcher::applyFilters(
				'getTaxonomyOptionsHtml',
				$htmlOpt,
				array(
					'type'     => $type,
					'settings' => $filter,
					'terms'    => $productBrand,
					'selected' => $brandSelected,
					'showed'   => $showedTerms,
					'counts'   => $countsTerms,
					'excludes' => $excludeIds,
					'includes' => $includeBrandId,
					'display'  => $layout,
					'class'    => $inLineClass,
				)
			);
		}

		$noActive    = $defSelected ? '' : 'wpfNotActive';
		$noActive    = $hiddenBrands ? 'wpfHidden' : $noActive;
		$preselected = $hiddenBrands ? ' wpfPreselected' : '';

		$blockStyle = ( ! $showFilter || ( ! $showAllBrands && self::$isLeerFilter ) ? 'display:none;' : '' ) . $blockStyle;
		if ( ! empty( $blockStyle ) ) {
			$this->setFilterCss( '#' . self::$blockId . ' {' . $blockStyle . '}' );
		}

		$description  = WooBeWoo_PF_Dispatcher::applyFilters( 'productLoopStart', '', $settings );
		$showCount    = $this->getFilterSetting( $settings, 'f_show_count', false ) ? ' wpfShowCount' : '';
		$hierarchical = $isHierarchical ? 'true' : 'false';
		$html         =
			'<div class="wpfFilterWrapper ' . $noActive . $showCount . $preselected . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $type ) .

				' data-radio="' . ( 'list' === $type ? '1' : '0' ) .
				'" data-query-logic="' . $logic . $notValues .
				'" data-query-children="' . ( $isIncludeChildren ? '1' : '0' ) .
				'" data-show-hierarchical="' . $hierarchical .
				'" data-taxonomy="pwb-brand' .
				'" data-hide-active="' . ( $hideEmptyActive ? '1' : '0' ) .
				'" data-show-all="' . ( (int) $showAllBrands ) . '"' .
				$filter['blockAttributes'] .
			'>';

		if ( '' !== $description ) {
			$html .= '<div class="data-brand-description" style="display:none;">' . $description . '</div>';
		}

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		if ( 'list' === $type && $this->getFilterSetting( $settings, 'f_show_search_input', false ) ) {
			$html .= '<div class="wpfSearchWrapper"><input class="wpfSearchFieldsFilter" type="text" placeholder="' . esc_html( $this->getFilterSetting( $settings, 'f_search_label', $labels['search'] ) ) . '"></div>';
		}
		$html .= '<div class="wpfCheckboxHier">';
		$html .= $htmlOpt;
		$html .= '</div>';// end wpfCheckboxHier
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateTagsFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateTagsFilterHtml( $filter, $filterSettings, $blockStyle, $key = 0, $viewId = '' ) {
		$settings = $this->getFilterSetting( $filter, 'settings', array() );
		$labels   = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'Tags' );

		$hidden_tags     = isset( $filter['settings']['f_hidden_tags'] ) ? $filter['settings']['f_hidden_tags'] : false;
		$includeTagsId   = ! empty( $filter['settings']['f_mlist[]'] ) ? explode( ',', $filter['settings']['f_mlist[]'] ) : false;
		$excludeIds      = $this->getExcludeTerms( $filter['settings'] );
		$hideEmpty       = $this->getFilterSetting( $settings, 'f_hide_empty', false );
		$hideEmptyActive = $hideEmpty && $this->getFilterSetting( $settings, 'f_hide_empty_active', false );

		$args = array(
			'parent'     => 0,
			'hide_empty' => $hideEmpty,
			'include'    => $includeTagsId,
		);

		$isCustomOrder  = $includeTagsId && ! empty( $settings['f_order_custom'] );
		$order          = ! $isCustomOrder && ! empty( $settings['f_sort_by'] ) ? $settings['f_sort_by'] : 'default';
		$isDefaultOrder = ( 'default' === $order );

		if ( $isCustomOrder || ! $isDefaultOrder ) {
			$args = array_merge(
				$args,
				array(
					'orderby'         => ( $isCustomOrder ? 'include' : 'name' ),
					'order'           => ( $isDefaultOrder ? 'asc' : $order ),
					'sort_as_numbers' => ( $isDefaultOrder ? false : $this->getFilterSetting( $settings, 'f_sort_as_numbers', false ) ),
				)
			);
		}

		$show_all_tags = isset( $filter['settings']['f_show_all_tags'] ) ? $filter['settings']['f_show_all_tags'] : false;
		$taxonomy      = 'product_tag';
		$filterName    = $this->getFilterSetting( $filter, 'name', 'product_tag' );
		$filterName   .= '_' . $key;
		list($showedTerms, $countsTerms, $showFilter, $allTerms) = $this->getShowedTerms( $taxonomy, $show_all_tags, $filterName );

		$productTag = $this->getTaxonomyHierarchy( $taxonomy, $args );
		if ( ! $productTag ) {
			return '';
		}

		$defSelected = $this->getFilterUrlData( $filterName );

		$tagSelected = $defSelected;
		if ( $tagSelected ) {
			if ( $tagSelected == $this->getFilterSetting( $settings, 'f_select_default_id' ) ) {
				$filter['is_ids'] = true;
			}
			$ids = explode( '|', $tagSelected );
			if ( count( $ids ) <= 1 ) {
				$ids = explode( ',', $tagSelected );
			}
			$tagSelected = $ids;

		} elseif ( $hidden_tags && $includeTagsId ) {
			$tagSelected      = $includeTagsId;
			$filter['is_ids'] = true;
		}

		$setCurTag = false;
		if ( $this->getFilterSetting( $settings, 'f_set_page_tag', false ) ) {
			$pageTaxonomies = $this->getFilterSetting( $filterSettings, 'page_taxonomies', array() );
			if ( ! empty( $pageTaxonomies ) && is_array( $pageTaxonomies ) ) {
				$pageTagId = $this->getFilterSetting( $pageTaxonomies, 'product_tag', 0, 1 );
				if ( $pageTagId ) {
					if ( empty( $tagSelected ) ) {
						$tagSelected      = array( $pageTagId );
						$filter['is_ids'] = true;
					} elseif ( $this->getFilterSetting( $filter, 'is_ids', false ) ) {
							$tagSelected[] = $pageTagId;
					} else {
						$tagElem = get_term_by( 'id', $pageTagId, 'product_tag', ARRAY_A );
						if ( $tagElem ) {
							$tagSelected[] = $tagElem['slug'];
						}
					}
					$setCurTag = true;
				}
			}
		}
		$layout      = $this->getFilterLayout( $settings, $filterSettings );
		$inLineClass = $layout['class'];

		$frontendTypes = array( 'list', 'dropdown', 'mul_dropdown' );
		$type          = $this->getFilterSetting( $settings, 'f_frontend_type', 'list', null, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$logic         = $this->getFilterSetting( $settings, 'f_query_logic', 'or', false, array( 'or', 'and' ) );
		$notIds        = '';
		$notValues     = '';
		if ( $hidden_tags ) {
			$type = 'list';
			if ( ! $includeTagsId && $excludeIds ) {
				$logic     = 'not';
				$notValues = '" data-not-ids="' . esc_attr( $excludeIds );
			}
		}
		$filter['settings']['f_frontend_type'] = $type;

		$htmlOpt = '';
		if ( $defSelected && ! $hideEmptyActive ) {
			$showedTerms = $allTerms;
			$showFilter  = true;
		}

		if ( in_array( $type, $frontendTypes ) ) {
			self::$leer = true;
			$htmlOpt    = $this->generateTaxonomyOptionsHtml( $productTag, $tagSelected, $filter, $excludeIds, '', $layout, false, $showedTerms, $countsTerms );
			if ( 'list' === $type ) {
				$maxHeight = $this->getFilterSetting( $settings, 'f_max_height', 0, true );
				if ( $maxHeight > 0 ) {
					$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterVerScroll {max-height:' . $maxHeight . 'px;}' );
				}
				$htmlOpt = '<ul class="wpfFilterVerScroll' . $inLineClass . '">' . $htmlOpt . '</ul>';
			} elseif ( 'dropdown' === $type ) {
				if ( ! empty( $filter['settings']['f_dropdown_first_option_text'] ) ) {
					$htmlOpt = '<option value="" data-slug="">' . esc_html( $filter['settings']['f_dropdown_first_option_text'] ) . '</option>' . $htmlOpt;
				} else {
					$htmlOpt = '<option value="" data-slug="">' . esc_html__( 'Select all', 'woo-product-filter' ) . '</option>' . $htmlOpt;
				}
				$htmlOpt = '<select aria-label="' . esc_html( $this->getRealDropdownLabel( $settings, __( 'Select tag', 'woo-product-filter' ) ) ) . '">' . $htmlOpt . '</select>';
				$logic   = 'or';
			} elseif ( 'mul_dropdown' === $type ) {
				$htmlOpt = $this->getMultiSelectHtml( $htmlOpt, $settings );
			}
		} else {
			$htmlOpt = WooBeWoo_PF_Dispatcher::applyFilters(
				'getTaxonomyOptionsHtml',
				$htmlOpt,
				array(
					'type'     => $type,
					'settings' => $filter,
					'terms'    => $productTag,
					'selected' => $tagSelected,
					'showed'   => $showedTerms,
					'counts'   => $countsTerms,
					'excludes' => $excludeIds,
					'includes' => false,
					'display'  => $layout,
					'class'    => $inLineClass,
					'show_all' => $show_all_tags,
					'view_id'  => $viewId,
				)
			);
		}

		$noActive    = $defSelected || $setCurTag ? '' : 'wpfNotActive';
		$noActive    = $hidden_tags ? 'wpfHidden' : $noActive;
		$preselected = $hidden_tags ? ' wpfPreselected' : '';

		$blockStyle = ( ! $showFilter || ( ! $show_all_tags && self::$isLeerFilter ) ? 'display:none;' : '' ) . $blockStyle;
		if ( ! empty( $blockStyle ) ) {
			$this->setFilterCss( '#' . self::$blockId . ' {' . $blockStyle . '}' );
		}

		$showCount = ! empty( $filter['settings']['f_show_count'] ) ? ' wpfShowCount' : '';
		$html      =
			'<div class="wpfFilterWrapper ' . $noActive . $showCount . $preselected . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $type ) .

				' data-query-logic="' . $logic . $notValues .
				'" data-taxonomy="product_tag' .
				'" data-hide-active="' . ( $hideEmptyActive ? '1' : '0' ) .
				'" data-show-all="' . ( (int) $show_all_tags ) . '"' .

				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		if ( 'list' === $type && $this->getFilterSetting( $settings, 'f_show_search_input', false ) ) {
			$html .= '<div class="wpfSearchWrapper"><input class="wpfSearchFieldsFilter" type="text" placeholder="' . esc_html( $this->getFilterSetting( $settings, 'f_search_label', $labels['search'] ) ) . '"></div>';
		}
		$html .= '<div class="wpfCheckboxHier">';
		$html .= $htmlOpt;
		$html .= '</div>';// end wpfCheckboxHier
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateAuthorFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateAuthorFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$settings = $this->getFilterSetting( $filter, 'settings', array() );
		$labels   = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'Author' );

		$roleNames  = ! empty( $filter['settings']['f_mlist[]'] ) ? explode( ',', $filter['settings']['f_mlist[]'] ) : false;
		$filterName = 'pr_author';

		// show all roles if user not make choise
		if ( ! $roleNames ) {
			if ( ! function_exists( 'get_editable_roles' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}
			$rolesMain = get_editable_roles();
			$roleNames = array();
			foreach ( $rolesMain as $key => $role ) {
				$roleNames[] = $key;
			}
		}

		$userExistList = array();
		foreach ( self::$filterExistsUsers as $userData ) {
			$userExistList[] = $userData['ID'];
		}

		$args = array(
			'role__in' => $roleNames,
			'fields'   => array( 'ID', 'display_name', 'user_nicename' ),
		);

		$usersMain = get_users( $args );

		$users             = array();
		$userSelectedSlugs = array();
		$userShowedIds     = array();

		foreach ( $usersMain as $key => $user ) {
			$u          = new stdClass();
			$u->term_id = $user->ID;
			$u->name    = $user->display_name;
			$u->slug    = $user->user_nicename;

			if ( $userExistList && in_array( $user->ID, $userExistList ) ) {
				$userShowedIds[] = $user->ID;
				$storeName       = get_user_meta( $user->ID, 'store_name', true );
				if ( '' !== $storeName ) {
					$u->name = $storeName;
				}
			}

			$users[] = $u;

			if ( strpos( WooBeWoo_PF_Req::getVar( 'pr_author', 'all', '' ), $user->user_nicename ) !== false ) {
				$userSelectedSlugs[] = $user->user_nicename;
				$filter['is_slugs']  = true;
			}
		}

		$layout = $this->getFilterLayout( $settings, $filterSettings );

		if ( $layout['is_ver'] ) {
			$this->setFilterCss( '#' . self::$blockId . ' {display: inline-block; min-width: auto;}' );
		}

		self::$leer = true;
		$htmlOpt    = $this->generateTaxonomyOptionsHtml( $users, $userSelectedSlugs, $filter, false, '', $layout, false, $userShowedIds );
		// 4.0.3: an Author block saved without a display type (3.x imports, hand-made blocks) is a list, as the other
		// blocks do; before, $wrapperStart and $wrapperEnd stayed undefined for it (PHP warning).
		$type                                  = $this->getFilterSetting( $settings, 'f_frontend_type', 'list', null, array( 'list', 'dropdown', 'mul_dropdown' ) );
		$filter['settings']['f_frontend_type'] = $type;

		if ( 'list' === $type ) {
			$maxHeight = $this->getFilterSetting( $settings, 'f_max_height', 0, true );
			if ( $maxHeight > 0 ) {
				$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterVerScroll {max-height:' . $maxHeight . 'px;}' );
			}
			$wrapperStart = '<ul class="wpfFilterVerScroll' . $layout['class'] . '">';
			$wrapperEnd   = '</ul>';
		} elseif ( 'dropdown' === $type ) {
			$wrapperStart = '<select>';
			if ( ! empty( $filter['settings']['f_dropdown_first_option_text'] ) ) {
				$htmlOpt = '<option value="" data-slug="">' . esc_html( $filter['settings']['f_dropdown_first_option_text'] ) . '</option>' . $htmlOpt;
			} else {
				$htmlOpt = '<option value="" data-slug="">' . esc_html__( 'Select all', 'woo-product-filter' ) . '</option>' . $htmlOpt;
			}
			$wrapperEnd = '</select>';
		} elseif ( 'mul_dropdown' === $type ) {
			$wrapperStart = '';
			$wrapperEnd   = '';
			$htmlOpt      = $this->getMultiSelectHtml( $htmlOpt, $settings );
		}

		$noActive = WooBeWoo_PF_Req::getVar( 'pr_author' ) ? '' : 'wpfNotActive';

		$html =
			'<div class="wpfFilterWrapper ' . $noActive . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $type ) .

				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		if ( 'list' === $type && $this->getFilterSetting( $settings, 'f_show_search_input', false ) ) {
			$html .=
				'<div class="wpfSearchWrapper">' .
					'<input class="wpfSearchFieldsFilter" type="text" placeholder="' . esc_html( $this->getFilterSetting( $settings, 'f_search_label', $labels['search'] ) ) . '">' .
				'</div>';
		}
		$html .= '<div class="wpfCheckboxHier">';
		$html .= $wrapperStart;
		$html .= $htmlOpt;
		$html .= $wrapperEnd;
		$html .= '</div>';// end wpfCheckboxHier
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateFeaturedFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateFeaturedFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$filterName = 'pr_featured';
		$settings   = $this->getFilterSetting( $filter, 'settings', array() );

		$layout      = $this->getFilterLayout( $settings, $filterSettings );
		$inLineClass = $layout['class'];

		if ( $layout['is_ver'] ) {
			$this->setFilterCss( '#' . self::$blockId . ' {display: inline-block; min-width: auto;}' );
		}

		$u          = new stdClass();
		$u->term_id = '1';
		$u->name    = $this->getFilterSetting( $filter['settings'], 'f_custom_title', __( 'Featured', 'woo-product-filter' ) );
		$u->slug    = '1';
		$feature[]  = $u;

		$featureSelected = array( WooBeWoo_PF_Req::getVar( $filterName ) );

		$frontendTypes                         = array( 'list' );
		$type                                  = $this->getFilterSetting( $filter['settings'], 'f_frontend_type', 'list', null, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$filter['settings']['f_frontend_type'] = $type;

		$htmlOpt = '';

		$selectDefaultId = WooBeWoo_PF_Dispatcher::applyFilters( 'getDefaultId', $filter['settings'] );
		if ( is_numeric( $selectDefaultId ) ) {
			$featureSelected[] = $selectDefaultId;
		}

		if ( in_array( $type, $frontendTypes ) ) {
			self::$leer = true;
			$htmlOpt    = $this->generateTaxonomyOptionsHtml( $feature, $featureSelected, $filter, false, '', $layout );
			$htmlOpt    = '<ul class="wpfFilterVerScroll' . $inLineClass . '">' . $htmlOpt . '</ul>';
		} else {
			$htmlOpt = WooBeWoo_PF_Dispatcher::applyFilters(
				'getTaxonomyOptionsHtml',
				$htmlOpt,
				array(
					'type'     => $type,
					'settings' => $filter,
					'terms'    => $feature,
					'selected' => $featureSelected,
					'display'  => $layout,
					'class'    => $inLineClass,
				)
			);
		}

		$noActive = WooBeWoo_PF_Req::getVar( 'pr_featured' ) ? '' : 'wpfNotActive';
		$html     =
			'<div class="wpfFilterWrapper ' . $noActive . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $filter['settings']['f_frontend_type'] ) .

				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		$html .= '<div class="wpfCheckboxHier">';
		$html .= $htmlOpt;
		$html .= '</div>';// end wpfCheckboxHier
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateOnSaleFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateOnSaleFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$filterName = 'pr_onsale';
		$settings   = $this->getFilterSetting( $filter, 'settings', array() );

		$defaultOnsale = $this->getFilterSetting( $settings, 'f_default_onsale', false );
		$hiddenOnsale  = $defaultOnsale && $this->getFilterSetting( $settings, 'f_hidden_onsale', false );

		$layout      = $this->getFilterLayout( $settings, $filterSettings );
		$inLineClass = $layout['class'];

		if ( $layout['is_ver'] ) {
			$this->setFilterCss( '#' . self::$blockId . ' {display: inline-block; min-width: auto;}' );
		}

		$labels = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'OnSale' );

		$label = $this->getFilterSetting( $settings, 'f_checkbox_label', $labels['onsale'] );

		$u          = new stdClass();
		$u->term_id = '1';
		$u->name    = $label;
		$u->slug    = '1';
		$onSale[]   = $u;

		$defSelected                           = $this->getFilterUrlData( $filterName );
		$onSaleSelected                        = $hiddenOnsale ? array( 1 ) : array( $defSelected );
		$frontendTypes                         = array( 'list' );
		$type                                  = $this->getFilterSetting( $filter['settings'], 'f_frontend_type', 'list', null, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$filter['settings']['f_frontend_type'] = $type;
		$htmlOpt                               = '';

		if ( in_array( $type, $frontendTypes ) ) {
			self::$leer = true;
			$htmlOpt    = $this->generateTaxonomyOptionsHtml( $onSale, $onSaleSelected, $filter, false, '', $layout );
			$htmlOpt    = '<ul class="wpfFilterVerScroll' . $inLineClass . '">' . $htmlOpt . '</ul>';
		} else {
			$htmlOpt = WooBeWoo_PF_Dispatcher::applyFilters(
				'getTaxonomyOptionsHtml',
				$htmlOpt,
				array(
					'type'     => $type,
					'settings' => $filter,
					'terms'    => $onSale,
					'selected' => $onSaleSelected,
					'display'  => $layout,
					'class'    => $inLineClass,
				)
			);
		}

		$noActive = $defSelected ? '' : 'wpfNotActive';
		if ( $hiddenOnsale ) {
			$noActive = 'wpfHidden wpfPreselected';
		}
		$html =
			'<div class="wpfFilterWrapper ' . $noActive . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $filter['settings']['f_frontend_type'] ) .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		$html .= '<div class="wpfCheckboxHier">';
		$html .= $htmlOpt;
		$html .= '</div>';// end wpfCheckboxHier
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateCustomFieldFilterHtml.
	 *
	 * @version 3.4.0
	 * @since   3.1.7
	 */
	public function generateCustomFieldFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$filterName = 'custom_field';
		// Fetch custom field filter options (checkbox/radio) for the 'product' post type
		$CustomOptions = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getCustomFieldFilterOptions( 'product' );
		$settings      = $this->getFilterSetting( $filter, 'settings', array() );
		$options       = $this->getFilterSetting( $settings, 'f_options[]', '' );
		$options       = explode( ',', $options );  // Convert string to array

		$frontendTypes = array( 'checkbox', 'radio' );

		$html = '';
		// Create an array to hold the headers we've already processed
		$processedHeaders = array();

		// Loop through enabled options and generate corresponding HTML for each
		foreach ( $options as $enabledOption ) {
			// Check if this option exists in custom field options
			if ( isset( $CustomOptions[ $enabledOption ] ) ) {

				$field       = $CustomOptions[ $enabledOption ];
				$name        = 'pc_' . $field['name'];
				$fieldLabel  = esc_html( $field['label'] );
				$fieldValues = $field['value'];
				$fieldType   = $field['type'];
				$htmlOpt     = '';
				$defSelected = $this->getFilterUrlData( $name );

				// IMPORTANT: key must match data-get-attribute
				$selectedArrval   = array();
				$selectedArrLower = array();
				if ( ! empty( $defSelected ) ) {
					$selectedArr      = is_array( $defSelected ) ? $defSelected : explode( '|', (string) $defSelected );
					$selectedArrval   = array_map( 'trim', $selectedArr );
					$selectedArrLower = array_map( 'strtolower', $selectedArrval );
				}
				// Prepare the HTML for checkboxes or radio buttons based on field type
				if ( $fieldType === 'checkbox' ) {
					foreach ( $fieldValues as $value ) {
						$term_id   = (string) $value;
						$term_slug = sanitize_title( $value );

						$checked = ( in_array( $term_slug, $selectedArrLower, true ) || in_array( $term_id, $selectedArrval, true ) ) ? ' checked="checked"' : '';

						$htmlOpt .= '
						<label class="woobewooCheckbox" data-term-id="' . esc_attr( $term_id ) . '" data-term-slug="' . esc_attr( $term_slug ) . '">
							<input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $term_id ) . '"' . $checked . ' />
							<span>' . esc_html( $value ) . '</span>
						</label>';
					}
				}

				if ( $fieldType === 'radio' ) {
					foreach ( $fieldValues as $value ) {
						$term_id   = (string) $value;
						$term_slug = sanitize_title( $value );

						$checked = ( in_array( $term_slug, $selectedArrLower, true ) || in_array( $term_id, $selectedArrval, true ) ) ? ' checked="checked"' : '';

						$htmlOpt .= '
						<label class="woobewooRadio" data-term-id="' . esc_attr( $term_id ) . '" data-term-slug="' . esc_attr( $term_slug ) . '">
							<input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $term_id ) . '"' . $checked . ' />
							<span>' . esc_html( $value ) . '</span>
						</label>';
					}
				}

				$noActive = $defSelected ? '' : 'wpfNotActive';
				$html    .= '<div class="wpfFilterWrapper ' . $noActive . '"'
					. $this->setFilterId()
					. ' data-filter-type="wpfCustomField"'
					. ' data-get-attribute="' . esc_attr( $name ) . '"'
					. ' data-display-type="' . esc_attr( $fieldType ) . '"'
					. $this->setCommonFitlerDataAttr( $filter, $name, $fieldType, $field['name'] )
					. $filter['blockAttributes']
					. '>';

				// Add filter header (if any)
				$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive, $fieldLabel );

				$html .= $this->generateDescriptionHtml( $filter );

				// Append the dynamically generated options (checkboxes/radio buttons)
				$html .= $htmlOpt;
				$html .= '</div>';
				$html .= '</div>';  // End wpfFilterWrapper
			}
		}

		// Generate final HTML for the filter

		return $html;
	}

	/**
	 * generateInStockFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateInStockFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$optionsAll = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'InStock' );

		$settings = $this->getFilterSetting( $filter, 'settings', array() );
		$options  = $this->getFilterSetting( $settings, 'f_options[]', '' );
		$options  = explode( ',', $options );

		$defSelected = $this->getFilterUrlData( 'pr_stock' );
		if ( empty( $defSelected ) ) {
			if ( $this->getFilterSetting( $settings, 'f_default_stock', false ) && $this->getFilterSetting( $settings, 'f_no_preselect', false ) ) {
				$defSelected = $this->getFilterSetting( $settings, 'f_hidden_stock_status' );
			}
		}

		$stockSelected = $defSelected;
		if ( $stockSelected ) {
			$stockSelected = explode( '|', $stockSelected );
		}

		$inStock = array();

		$changeNames = ( $this->getFilterSetting( $settings, 'f_status_names', '' ) == 'on' );
		$names       = array(
			'instock'     => 'in',
			'outofstock'  => 'out',
			'onbackorder' => 'on',
		);
		$i           = 0;
		foreach ( $options as $key ) {
			if ( isset( $optionsAll[ $key ] ) ) {
				++$i;
				$u          = new stdClass();
				$u->term_id = $i;
				$u->name    = $changeNames ? $this->getFilterSetting( $settings, 'f_stock_statuses[' . $names[ $key ] . ']', $optionsAll[ $key ] ) : $optionsAll[ $key ];
				$u->name    = $u->name;
				$u->slug    = $key;
				$inStock[]  = $u;
			}
		}

		$frontendTypes                         = array( 'dropdown', 'list' );
		$type                                  = $this->getFilterSetting( $filter['settings'], 'f_frontend_type', 'dropdown', null, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$filter['settings']['f_frontend_type'] = $type;
		$filter['is_slugs']                    = true;
		$htmlOpt                               = '';

		if ( in_array( $type, $frontendTypes ) ) {
			self::$leer = true;
			$htmlOpt    = $this->generateTaxonomyOptionsHtml( $inStock, $stockSelected, $filter, false, '', false );
			if ( 'list' === $type ) {
				$htmlOpt = '<ul class="wpfFilterVerScroll">' . $htmlOpt . '</ul>';
			} elseif ( 'dropdown' === $type ) {
				$htmlOpt = '<option value="" data-slug="">' . esc_html( $this->getFilterSetting( $settings, 'f_dropdown_first_option_text', __( 'Select all', 'woo-product-filter' ) ) ) . '</option>' . $htmlOpt;
				$htmlOpt = '<select aria-label="' . esc_html( $this->getRealDropdownLabel( $settings, __( 'Stock status', 'woo-product-filter' ) ) ) . '">' . $htmlOpt . '</select>';
				$logic   = 'or';
			}
		} else {
			$htmlOpt = WooBeWoo_PF_Dispatcher::applyFilters(
				'getTaxonomyOptionsHtml',
				$htmlOpt,
				array(
					'type'     => $type,
					'settings' => $filter,
					'terms'    => $inStock,
					'selected' => $stockSelected,
				)
			);
		}

		$noActive = $defSelected ? '' : 'wpfNotActive';
		$html     =
			'<div class="wpfFilterWrapper ' . $noActive . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, 'pr_stock', $filter['settings']['f_frontend_type'] ) .

				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		$html .= $htmlOpt;
		$html .= '</div>'; // end wpfFilterContent
		$html .= '</div>'; // end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateRatingFilterHtml.
	 *
	 * @version 3.4.0
	 */
	public function generateRatingFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$filterName     = 'pr_rating';
		$ratingSelected = WooBeWoo_PF_Req::getVar( $filterName );

		$settings                              = $this->getFilterSetting( $filter, 'settings', array() );
		$type                                  = $this->getFilterSetting( $settings, 'f_frontend_type', 'list', null, array( 'list', 'dropdown', 'mul_dropdown' ) );
		$filter['settings']['f_frontend_type'] = $type;
		$addText                               = $this->getFilterSetting( $settings, 'f_add_text', __( 'and up', 'woo-product-filter' ) );
		$addText5                              = $this->getFilterSetting( $settings, 'f_add_text5', __( '5 only', 'woo-product-filter' ) );
		$useExactValues                        = $this->getFilterSetting( $settings, 'f_use_exact_values', false );

		$wrapperStart = '<ul class="wpfFilterVerScroll">';
		$wrapperEnd   = '</ul>';

		if ( ! $useExactValues ) {
			$ratingItems = array(
				array( '1', $addText5, '5-5' ),
				array( '2', '4 ' . $addText, '4-5' ),
				array( '3', '3 ' . $addText, '3-5' ),
				array( '4', '2 ' . $addText, '2-5' ),
				array( '5', '1 ' . $addText, '1-5' ),
			);
		} else {
			$ratingItems = array(
				array( '1', '5', '5' ),
				array( '2', '4', '4' ),
				array( '3', '3', '3' ),
				array( '4', '2', '2' ),
				array( '5', '1', '1' ),
			);
		}

		$rating = array();

		foreach ( $ratingItems as $item ) {
			$u          = new stdClass();
			$u->term_id = $item[2];
			$u->name    = $item[1];
			$u->slug    = $item[2];
			$rating[]   = $u;
		}
		$layout = $this->getFilterLayout( $settings, $filterSettings );

		if ( ! is_array( $ratingSelected ) ) {
			$ratingSelected = array( $ratingSelected );
		}

		self::$leer = true;
		$htmlOpt    = $this->generateTaxonomyOptionsHtml( $rating, $ratingSelected, $filter, false, '', $layout );

		if ( 'list' === $type ) {
			$wrapperStart = '<ul class="wpfFilterVerScroll' . $layout['class'] . '">';
			$wrapperEnd   = '</ul>';
		} elseif ( 'dropdown' === $type ) {
			$wrapperStart = '<select aria-label="' . esc_html( $this->getRealDropdownLabel( $settings, __( 'Rating', 'woo-product-filter' ) ) ) . '">';
			$text         = $this->getFilterSetting( $settings, 'f_dropdown_first_option_text' );

			if ( ! empty( $text ) ) {
				$htmlOpt = '<option value="" data-slug="">' . esc_html( $text ) . '</option>' . $htmlOpt;
			} else {
				$htmlOpt = '<option value="" data-slug="">' . esc_html__( 'Select all', 'woo-product-filter' ) . '</option>' . $htmlOpt;
			}
			$wrapperEnd = '</select>';
		} elseif ( 'mul_dropdown' === $type ) {
			$wrapperStart = '<select multiple>';
			$wrapperEnd   = '</select>';
		}

		$noActive = WooBeWoo_PF_Req::getVar( $filterName ) ? '' : 'wpfNotActive';

		$html =
			'<div class="wpfFilterWrapper ' . $noActive . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $type ) .

				$filter['blockAttributes'] .
			'>';

		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		$html .= '<div class="wpfCheckboxHier">';
		$html .= $wrapperStart;
		$html .= $htmlOpt;
		$html .= $wrapperEnd;
		$html .= '</div>';// end wpfCheckboxHier
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateAttributeFilterHtml.
	 *
	 * @version 3.4.7
	 */
	public function generateAttributeFilterHtml( $filter, $filterSettings, $blockStyle, $key = 1, $viewId = '' ) {
		$settings                              = $this->getFilterSetting( $filter, 'settings', array() );
		$labels                                = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getFilterLabels( 'Attribute' );
		$frontendTypes                         = array( 'list', 'radio', 'dropdown', 'mul_dropdown' );
		$hidden_atts                           = $this->getFilterSetting( $settings, 'f_hidden_attributes', false );
		$type                                  = $hidden_atts ? 'list' : $this->getFilterSetting( $settings, 'f_frontend_type', 'list', null, WooBeWoo_PF_Dispatcher::applyFilters( 'getFrontendFilterTypes', $frontendTypes, $filter['id'] ) );
		$filter['settings']['f_frontend_type'] = $type;

		$includeAttsId   = ( ! empty( $settings['f_mlist[]'] ) ) ? explode( ',', $settings['f_mlist[]'] ) : false;
		$attrId          = $this->getFilterSetting( $settings, 'f_list', 0, true );
		$excludeIds      = $this->getExcludeTerms( $settings );
		$hideEmpty       = $this->getFilterSetting( $settings, 'f_hide_empty', false );
		$hideEmptyActive = $hideEmpty && $this->getFilterSetting( $settings, 'f_hide_empty_active', false );
		$hideBySingle    = $hideEmpty && $this->getFilterSetting( $settings, 'f_hide_by_single', false );

		$args = array(
			'parent'     => 0,
			'hide_empty' => $hideEmpty,
			'include'    => $includeAttsId,
		);

		$isCustomOrder  = $includeAttsId && ! empty( $settings['f_order_custom'] );
		$order          = ! $isCustomOrder && ! empty( $settings['f_sort_by'] ) ? $settings['f_sort_by'] : 'default';
		$isDefaultOrder = ( 'default' === $order );

		if ( $isCustomOrder || ! $isDefaultOrder ) {
			$args = array_merge(
				$args,
				array(
					'orderby'         => ( $isCustomOrder ? 'include' : 'name' ),
					'order'           => ( $isDefaultOrder ? 'asc' : $order ),
					'sort_as_numbers' => ( $isDefaultOrder ? false : $this->getFilterSetting( $settings, 'f_sort_as_numbers', false ) ),
				)
			);
		}

		$needIndex = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getView()->needIndex;
		$index     = ( isset( $filter['name'] ) && in_array( $filter['name'], $needIndex ) ) ? "_{$key}" : ''; // 4.0: blocks written by the wizard / builder may carry no legacy "name".

		$isCustom = ! empty( $filter['custom_taxonomy'] );
		if ( $isCustom ) {
			$customTaxonomy = $filter['custom_taxonomy'];
			$attrName       = $customTaxonomy->attribute_name;
			$attrSlug       = $customTaxonomy->attribute_slug;
			$attrLabel      = strtolower( $customTaxonomy->attribute_label );
			$filterNameSlug = $attrSlug;
			$filterName     = "{$customTaxonomy->filter_name}{$index}";
		} else {
			$attrName       = wc_attribute_taxonomy_name_by_id( (int) $attrId );
			$attrLabel      = strtolower( wc_attribute_label( $attrName ) );
			$filterNameSlug = str_replace( 'pa_', '', $attrName );
			$filterName     = "wpf_filter_{$filterNameSlug}{$index}";
		}
		$attrLabel = wp_strip_all_tags( $attrLabel );

		$logic     = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getAttrFilterLogic();
		$logicSlug = $this->getFilterSetting( $settings, 'f_query_logic', 'or', false, array_keys( $logic['loop'] ) );
		$notIds    = '';
		$notValues = '';
		if ( $hidden_atts ) {
			if ( ! $includeAttsId && $excludeIds ) {
				$logicSlug = 'not';
				$notValues = '" data-not-ids="' . esc_attr( $excludeIds );
			}
		}

		$show_all_atts = isset( $filter['settings']['f_show_all_attributes'] ) ? $filter['settings']['f_show_all_attributes'] : false;

		// add additional slug for filter name if logic is out of standard woocmmerce filter
		if ( 'not_in' == $logicSlug ) {
			$filterName    = 'pr_' . $filterName;
			$show_all_atts = true;
		}

		$openOneByOne                   = $this->getFilterSetting( $filterSettings['settings'], 'open_one_by_one' );
		$displayOnlyDescendantsСategory = $this->getFilterSetting( $filterSettings['settings'], 'display_only_descendants_category' );

		if ( $openOneByOne && $displayOnlyDescendantsСategory ) {
			list( $showedTerms, $countsTerms, $showFilter, $allTerms ) = $this->getShowedTermsByLevel( $attrName, $show_all_atts, $key );
			$productAttr = $this->getTaxonomyByShowedTerms( $showedTerms, $attrName );
		} else {
			list($showedTerms, $countsTerms, $showFilter, $allTerms) = $this->getShowedTerms( $attrName, $show_all_atts, $filterName );
		}

		// doing the sorting through the hook while some themes/plugins impose their own
		if ( $isCustomOrder ) {
			$args['wpf_orderby'] = implode( ',', array_map( 'absint', $includeAttsId ) );
			add_filter( 'terms_clauses', array( $this, 'wpfAddTermsClauses' ), 99, 3 );
		}
		if ( $isCustom ) {
			$custArgs = array(
				'wpf_fbv'   => $this->getFilterSetting( $filterSettings['settings'], 'filtering_by_variations' ),
				'all_attrs' => $this->getFilterSetting( $settings, 'f_show_all_attributes', false ),
			);
		}

		if ( ! isset( $productAttr ) ) {
			$productAttr = $isCustom ? WooBeWoo_PF_Dispatcher::applyFilters( 'getCustomTerms', array(), $attrSlug, array_merge( $args, $custArgs ) ) : $this->getTaxonomyHierarchy( $attrName, $args );
			remove_filter( 'terms_clauses', array( $this, 'wpfAddTermsClauses' ), 99, 3 );

			if ( ! $productAttr ) {
				return '';
			}
		}

		$defSelected  = $this->getFilterUrlData( $filterName );
		$attrSelected = $defSelected;
		if ( $attrSelected ) {
			if ( $attrSelected == $this->getFilterSetting( $settings, 'f_select_default_id' ) ) {
				$attrSelected     = explode( '|', $attrSelected );
				$filter['is_ids'] = true;
			} else {
				$delimetrList = array_values( $logic['delimetr'] );
				foreach ( $delimetrList as $delimetr ) {
					$slugs = explode( $delimetr, $attrSelected );
					if ( count( $slugs ) > 1 ) {
						break;
					}
				}
			}
		} elseif ( $hidden_atts && $includeAttsId ) {
			$attrSelected     = $includeAttsId;
			$filter['is_ids'] = true;
		}
		if ( ! empty( $slugs ) ) {
			$changeToId = false;

			$keyId = WooBeWoo_PF_Dispatcher::applyFilters(
				'woobewoo_pf_get_acf_meta_key_id',
				false,
				$filterName
			);

			if ( $keyId ) {
				$changeToId = true;
			}

			foreach ( $slugs as &$value ) {
				$value = ( $changeToId && ! is_numeric( $value ) ) ?
					WooBeWoo_PF_Frame::_()->getModule( 'meta' )->getModel( 'meta_values' )->getMetaValueId( $keyId, $value ) :
					strtolower( urlencode( $value ) );
			}

			$attrSelected = $slugs;
		}

		$layout      = $this->getFilterLayout( $settings, $filterSettings );
		$inLineClass = $layout['class'];

		$htmlOpt = '';
		if ( $defSelected && ! $hideEmptyActive ) {
			$showedTerms = ( ! empty( $allTerms ) ) ? $allTerms : false;
			$showFilter  = true;
		}

		if ( in_array( $type, $frontendTypes ) ) {

			self::$leer = true;
			$htmlOpt    = ( ! empty( $productAttr ) ) ? $this->generateTaxonomyOptionsHtml( $productAttr, $attrSelected, $filter, $excludeIds, '', $layout, false, $showedTerms, $countsTerms ) : '';

			if ( 'list' == $type || 'radio' == $type ) {
				$maxHeight = $this->getFilterSetting( $settings, 'f_max_height', 0, true );
				if ( $maxHeight > 0 ) {
					$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterVerScroll {max-height:' . $maxHeight . 'px;}' );
				}
				$htmlOpt = '<ul class="wpfFilterVerScroll' . $inLineClass . '">' . $htmlOpt . '</ul>';
			} elseif ( 'dropdown' == $type ) {
				$htmlOpt =
					'<select aria-label="' . esc_html( $this->getRealDropdownLabel( $settings, __( 'Select', 'woo-product-filter' ) ) ) . '"><option value="" data-slug="">' .
					esc_html( $this->getFilterSetting( $settings, 'f_dropdown_first_option_text', __( 'Select all', 'woo-product-filter' ) ) ) .
					'</option>' . $htmlOpt . '</select>';
			} elseif ( 'mul_dropdown' == $type ) {
				$htmlOpt = $this->getMultiSelectHtml( $htmlOpt, $settings );
			}
		} else {
			$htmlOpt = WooBeWoo_PF_Dispatcher::applyFilters(
				'getTaxonomyOptionsHtml',
				$htmlOpt,
				array(
					'type'     => $type,
					'settings' => $filter,
					'terms'    => $productAttr,
					'selected' => $attrSelected,
					'showed'   => $showedTerms,
					'counts'   => $countsTerms,
					'excludes' => $excludeIds,
					'includes' => false,
					'display'  => $layout,
					'class'    => $inLineClass,
				)
			);
		}

		$blockStyle = ( ! $showFilter || ( ! $show_all_atts && self::$isLeerFilter ) ? 'display:none;' : '' ) . $blockStyle;
		if ( ! empty( $blockStyle ) ) {
			$this->setFilterCss( '#' . self::$blockId . ' {' . $blockStyle . '}' );
		}

		$noActive  = $defSelected ? '' : 'wpfNotActive';
		$noActive  = $hidden_atts ? 'wpfHidden' : $noActive;
		$showCount = ! empty( $filter['settings']['f_show_count'] ) ? ' wpfShowCount' : '';

		$preselected = $hidden_atts ? ' wpfPreselected' : '';

		$html =
			'<div class="wpfFilterWrapper ' . $noActive . $showCount . $preselected . '"' .

				$this->setFilterId() .
				$this->setCommonFitlerDataAttr( $filter, $filterName, $type, esc_attr( $filterNameSlug ) ) .

				' data-query-logic="' . $logicSlug . $notValues .
				'" data-radio="' . ( 'radio' === $type ? '1' : '0' ) .
				'" data-taxonomy="' . esc_attr( $attrName ) .
				'" data-label="' . esc_attr( '' !== $attrLabel ? $attrLabel : $filterNameSlug ) .
				'" data-hide-active="' . ( $hideEmptyActive ? '1' : '0' ) .
				'" data-show-all="' . ( (int) $show_all_atts ) .
				'" data-hide-single="' . ( (int) $hideBySingle ) . '"' .
				$filter['blockAttributes'] .
			'>';
		$html .= $this->generateFilterHeaderHtml( $filter, $filterSettings, $noActive );
		$html .= $this->generateDescriptionHtml( $filter );
		$html .= $this->generateSearchFieldList( '<div class="wpfCheckboxHier">' . $htmlOpt . '</div>', $settings, $labels );
		$html .= '</div>';// end wpfFilterContent
		$html .= '</div>';// end wpfFilterWrapper

		return $html;
	}

	/**
	 * generateSearchFieldList.
	 *
	 * @version 3.3.1
	 */
	public function generateSearchFieldList( $html, $settings, $labels ) {
		$type = $this->getFilterSetting( $settings, 'f_frontend_type', 'list' );
		if ( ( 'list' != $type && 'radio' != $type ) ||
			! $this->getFilterSetting(
				$settings,
				'f_show_search_input',
				false
			) ) {
			return $html;
		}

		$search = '<div class="wpfSearchWrapper"><input class="wpfSearchFieldsFilter passiveFilter" type="text" placeholder="' .
			esc_html( $this->getFilterSetting( $settings, 'f_search_label', $labels['search'] ) ) . '">';

		if ( $this->getFilterSetting( $settings, 'f_show_search_button', false ) ) {
			$search .= '<button></button>';
		}
		$search .= '</div>';
		if ( $this->getFilterSetting( $settings, 'f_search_position', 'before' ) == 'after' ) {
			$html .= $search;
		} else {
			$html = $search . $html;
		}
		return $html;
	}

	/**
	 * Get current taxonomy terms (as exception right now we use it also with acf meta).
	 *
	 * @param string $taxonomy
	 * @param bool   $showAll
	 *
	 * @return array
	 */
	public function getShowedTerms( $taxonomy, $showAll, $filterName = '' ) {
		$showFilter       = true;
		$showedTerms      = false;
		$countsTerms      = false;
		$allTerms         = false;
		$terms            = self::$filterExistsTerms;
		$withoutFiltering = self::$filterExistsTermsWithotFiltering;

		if ( is_array( $terms ) ) {
			$countsTerms = array();

			if ( isset( $terms[ $taxonomy ] ) ) {
				if ( ! $showAll ) {
						$showedTerms = array_keys( $terms[ $taxonomy ] );
				}
				$countsTerms = $terms[ $taxonomy ];

			} elseif ( ! $showAll ) {
				$showedTerms = array();
			}
			if ( ! $showAll && empty( $showedTerms ) ) {
				$showFilter = false;
			}
			if ( ! self::$currentFilterRecount && isset( $withoutFiltering[ $taxonomy ] ) ) {
				$countsTerms = $withoutFiltering[ $taxonomy ];
			}
		}

		if ( ! $showAll ) {
			$allTerms = empty( $withoutFiltering[ $taxonomy ] ) ? array() : array_keys( $withoutFiltering[ $taxonomy ] );
		}

		return array( $showedTerms, $countsTerms, $showFilter, $allTerms );
	}

	public function getShowedTermsByLevel( $taxonomy, $showAll, $level ) {
		$showFilter       = true;
		$showedTerms      = false;
		$countsTerms      = false;
		$allTerms         = false;
		$terms            = self::$filterExistsTerms;
		$withoutFiltering = self::$filterExistsTermsWithotFiltering;

		if ( is_array( $terms ) ) {
			$countsTerms = array();

			if ( isset( $terms[ $taxonomy . '_hierarchical' ] ) && isset( $terms[ $taxonomy . '_hierarchical' ][ $level ] ) ) {
				if ( ! $showAll ) {
					$showedTerms = array_keys( $terms[ $taxonomy . '_hierarchical' ][ $level ] );
				}

				$countsTerms = $terms[ $taxonomy . '_hierarchical' ][ $level ];
			}

			if ( ! self::$currentFilterRecount && isset( $withoutFiltering[ $taxonomy . '_hierarchical' ][ $level ] ) ) {
				$countsTerms = $withoutFiltering[ $taxonomy . '_hierarchical' ][ $level ];
			}
		}

		if ( ! $showAll && isset( $withoutFiltering[ $taxonomy . '_hierarchical' ] ) && isset( $withoutFiltering[ $taxonomy . '_hierarchical' ][ $level ] ) ) {
			$allTerms = array_keys( $withoutFiltering[ $taxonomy . '_hierarchical' ][ $level ] );
		}

		return array( $showedTerms, $countsTerms, $showFilter, $allTerms );
	}

	public function getTaxonomyByShowedTerms( $showedTerms, $taxonomy ) {
		if ( empty( $showedTerms ) || ! is_array( $showedTerms ) || empty( $taxonomy ) ) {
			return array();
		}

		$args = array(
			'include'    => $showedTerms,
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		);

		$terms = get_terms( $args );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$result = array();
		foreach ( $terms as $term ) {
			$result[ $term->term_id ] = $term;
		}

		$this->setLeerFilter( false );
		return $result;
	}

	public function wpfAddTermsClauses( $clauses, $taxonomies, $args ) {
		if ( isset( $args['wpf_orderby'] ) ) {
			$clauses['orderby'] = ' ORDER BY FIELD( t.term_id, ' . $args['wpf_orderby'] . ')';
		}
		return $clauses;
	}

	public function wpfGetTermsOrderby( $orderby, $args ) {
		return isset( $args['wpf_orderby'] ) ? 'FIELD( t.term_id, ' . $args['wpf_orderby'] . ')' : $orderby;
	}

	/**
	 * Recursively get taxonomy and its children.
	 *
	 * @version 3.4.0
	 *
	 * @param string $taxonomy
	 * @param int    $parent - parent term id
	 * @return array
	 */
	public function getTaxonomyHierarchy( $taxonomy, $argsIn, $parent = true ) {
		// only 1 taxonomy
		$taxonomy = is_array( $taxonomy ) ? array_shift( $taxonomy ) : $taxonomy;
		// get all direct descendants of the $parent
		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => $argsIn['hide_empty'],
		);
		if ( isset( $argsIn['order'] ) ) {
			$args['orderby'] = ! empty( $argsIn['orderby'] ) ? $argsIn['orderby'] : 'name';
			$args['order']   = $argsIn['order'];
		}

		if ( ! empty( $argsIn['include'] ) ) {
			$args['include'] = $argsIn['include'];
		}

		if ( ! empty( $argsIn['parent'] ) && 0 !== $argsIn['parent'] ) {
			$args['parent'] = $argsIn['parent'];
		} else {
			$args['parent'] = 0;
		}

		if ( '' === $taxonomy ) {
			return false;
		}

		if ( 'product_cat' === $taxonomy && $parent ) {
			$args['parent'] = 0;
		}

		if ( ! empty( $argsIn['include'] ) ) {
			$args['include']       = $argsIn['include'];
			$args['parent']        = '';
			$argsIn['only_parent'] = true;
			if ( ! empty( $argsIn['wpf_orderby'] ) ) {
				$args['wpf_orderby'] = $argsIn['wpf_orderby'];
			}
		}

		$terms = get_terms( $args );
		// prepare a new array.  these are the children of $parent
		// we'll ultimately copy all the $terms into this new array, but only after they
		// find their own children

		if ( isset( $argsIn['sort_as_numbers'] ) && $argsIn['sort_as_numbers'] ) {
			$terms = WooBeWoo_PF_Dispatcher::applyFilters( 'sortAsNumbers', $terms, $args['order'] );
		}

		$children = array();
		// go through all the direct descendants of $parent, and gather their children
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( empty( $argsIn['only_parent'] ) ) {
					if ( ! empty( $term->term_id ) ) {
						$args = array(
							'hide_empty' => $argsIn['hide_empty'],
							'parent'     => $term->term_id,
						);
						if ( isset( $argsIn['order'] ) ) {
							$args['order']   = $argsIn['order'];
							$args['orderby'] = ! empty( $argsIn['orderby'] ) ? $argsIn['orderby'] : 'name';
						}

						// recurse to get the direct descendants of "this" term
						$term->children = $this->getTaxonomyHierarchy( $taxonomy, $args, false );
					}
				}
				// add the term to our new array
				$children[ $term->term_id ] = $term;
			}
		}
		// send the results back to the caller
		return $children;
	}

	/**
	 * wpfGetFilteredPriceFromProductList.
	 *
	 * @version 3.4.7
	 */
	public function wpfGetFilteredPriceFromProductList( $settings, $listTable, $convert = true, $dec = 0, $tax = '' ) {
		global $wpdb;

		if (
			! is_string( $listTable ) ||
			'' === $listTable ||
			! preg_match( '/^[A-Za-z0-9_]+$/', $listTable ) ) {
			return false;
		}

		$dec = absint( $dec );

		list( $tax, $taxSql ) = WooBeWoo_PF_Dispatcher::applyFilters( 'priceTax', array( '', '' ), 'add', $settings );
		$module               = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' );
		$metas                = apply_filters( 'woocommerce_price_filter_meta_keys', array( '_price' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$metaIds              = array();
		$wpfMeta              = true;

		$query = false;
		if ( class_exists( 'WooCommerceB2B' ) && WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel()->get( 'use_wcb2b_prices' ) == 1 ) {
			$user   = wp_get_current_user();
			$userId = $user ? $user->ID : 0;
			if ( $userId ) {
				$groupId = get_user_meta( $userId, 'wcb2b_group', true );
				if ( ! empty( $groupId ) ) {
					$metaId = $module->getMetaKeyId( 'wcb2b_product_group_prices' );
					if ( $metaId ) {
						if ( empty( $dec ) ) {
							$sql = "SELECT min( FLOOR( value{$taxSql} ) ) as wpfMinPrice, max( CEILING( value{$taxSql} ) ) as wpfMaxPrice ";
						} else {
							$sql = "SELECT min( ROUND( value{$taxSql}, {$dec} ) ) as wpfMinPrice, max( ROUND( value{$taxSql}, {$dec} ) ) as wpfMaxPrice";
						}
						$query = $sql . ' FROM ' . $listTable . ' AS wpf_temp ' .
							' INNER JOIN @__meta_data pm ON (pm.product_id=wpf_temp.ID)' .
							' INNER JOIN @__meta_values vm ON (vm.id=pm.val_id)' .
							' WHERE pm.key_id=' . $metaId . ' AND vm.key_id=' . $metaId . " AND vm.key2='" . esc_sql( $groupId ) . "'";

					}
				}
			}
		}
		if ( empty( $query ) ) {
			foreach ( $metas as $key ) {
				$id = $module->getMetaKeyId( $key );
				if ( $id ) {
					$metaIds[] = $id;
				} else {
					$wpfMeta = false;
					break;
				}
			}
			if ( $wpfMeta ) {
				if ( empty( $dec ) ) {
					$sql = "SELECT min( FLOOR( val_dec{$taxSql} ) ) as wpfMinPrice, max( CEILING( val_dec{$taxSql} ) ) as wpfMaxPrice ";
				} else {
					$sql = "SELECT min( ROUND( val_dec{$taxSql}, {$dec} ) ) as wpfMinPrice, max( ROUND( val_dec{$taxSql}, {$dec} ) ) as wpfMaxPrice";
				}
				$query = $sql . ' FROM ' . $listTable . ' AS wpf_temp ' .
					' INNER JOIN @__meta_data pm ON (pm.product_id=wpf_temp.ID)
					WHERE key_id IN (' . implode( ',', $metaIds ) . ')';

			} else {
				if ( empty( $dec ) ) {
					$sql = "SELECT min( FLOOR( meta_value{$taxSql} ) ) as wpfMinPrice, max( CEILING( meta_value{$taxSql} ) ) as wpfMaxPrice ";
				} else {
					$sql = "SELECT min( ROUND( meta_value{$taxSql}, {$dec} ) ) as wpfMinPrice, max( ROUND( meta_value{$taxSql}, {$dec} ) ) as wpfMaxPrice";
				}
				$query = $sql . ' FROM ' . $listTable . ' AS wpf_temp ' .
					' INNER JOIN ' . $wpdb->postmeta . ' pm ON (pm.post_id=wpf_temp.ID)
					WHERE meta_key IN (\'' . implode( "','", array_map( 'esc_sql', $metas ) ) . '\')';
			}
		}

		$price = WooBeWoo_PF_Db::get( $query, 'row', OBJECT );

		if ( $price && $convert ) {
			$price->wpfMaxPrice = $module->getCurrencyPrice( (float) $price->wpfMaxPrice, $dec );
			$price->wpfMinPrice = $module->getCurrencyPrice( (float) $price->wpfMinPrice, $dec );
		}

		if ( '' !== $tax ) {
			$price->tax = $tax;
		}

		return $price;
	}

	public function wpfGetFilteredPrice( $convert = true, $args = null, $dec = 0 ) {
		return self::$filterExistsPrices;
	}

	protected function generateTaxonomyOptionsHtmlFromPro( $filterItemList, $selectedElem, $filter = false, $excludeIds = false, $pre = '', $layout = 0, $includeIds = false, $showedTerms = false, $countsTerms = false ) {
		self::$leer = true;
		return $this->generateTaxonomyOptionsHtml( $filterItemList, $selectedElem, $filter, $excludeIds, $pre, $layout, $includeIds, $showedTerms, $countsTerms );
	}

	/**
	 * generateTaxonomyOptionsHtml.
	 *
	 * @version 3.4.0
	 */
	private function generateTaxonomyOptionsHtml( $filterItemList, $selectedElem, $filter = false, $excludeIds = false, $pre = '', $layout = 0, $includeIds = false, $showedTerms = false, $countsTerms = false, $itemLevel = 0, $currentCategoryId = 0 ) {
		$html     = '';
		$settings = $this->getCurrentSettings();
		$options  = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel( 'options' )->getAll();

		if ( $excludeIds && ! is_array( $excludeIds ) ) {
			$excludeIds = explode( ',', $excludeIds );
		}
		if ( $includeIds && ! is_array( $includeIds ) ) {
			$includeIds = explode( ',', $includeIds );
		}
		$showCount            = $this->getFilterSetting( $filter['settings'], 'f_show_count' );
		$showImage            = $this->getFilterSetting( $filter['settings'], 'f_show_images', false );
		$allProductsFiltering = $this->getFilterSetting( $settings['settings'], 'all_products_filtering', false );
		if ( $allProductsFiltering && ( ! empty( $filter['custom_taxonomy'] ) || ! empty( $filter['custom_meta'] ) ) ) {
			$allProductsFiltering = false;
		}

		if ( $showImage ) {
			$imgSize = array( $this->getFilterSetting( $filter['settings'], 'f_images_width', 20 ), $this->getFilterSetting( $filter['settings'], 'f_images_height', 20 ) );
		}
		$type    = $this->getFilterSetting( $filter['settings'], 'f_frontend_type', 'list' );
		$isMulti = ( 'multi' === $type );

		$collapsibleList = WooBeWoo_PF_Dispatcher::applyFilters(
			'woobewoo_pf_get_collapsible_filter_options',
			array( 'multi' ),
			$filter['id']
		);

		if ( in_array( $type, $collapsibleList ) ) {
			$isCollapsible = $this->getFilterSetting( $filter['settings'], 'f_multi_collapsible', false );
		}

		$isHierarchical = $this->getFilterSetting( $filter['settings'], 'f_show_hierarchical', false );
		$hideParent     = $isHierarchical && $this->getFilterSetting( $filter['settings'], 'f_hide_parent', false );
		$hideAllParent  = $isHierarchical && $this->getFilterSetting( $filter['settings'], 'f_hide_all_parent', false );
		$showCustomTags = $this->getFilterSetting( $filter['settings'], 'f_custom_tags', false );
		$titleTag       = $this->getFilterSetting( $filter['settings'], 'f_custom_tags_settings[title_1]', 0 );
		$menuMode       = ( 'mul_dropdown' == $type || 'multi' == $type ? false : $this->getFilterSetting( $filter['settings'], 'f_menu_mode', false ) );
		if ( $pre ) {
			$preCount = count( explode( ';', $pre ) );

			if ( 9 <= $preCount ) {
				$preCount = 4;
			} elseif ( 6 <= $preCount ) {
				$preCount = 3;
			} else {
				$preCount = 2;
			}

			$titleTag = $this->getFilterSetting( $filter['settings'], 'f_custom_tags_settings[title_' . $preCount . ']', 0 );
		}
		$titleTag = $titleTag && $showCustomTags ? WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getFilterTagsList()[ $titleTag ] : 'span';

		if ( is_array( $layout ) && 'dropdown' != $type && 'mul_dropdown' != $type ) {
			if ( $layout['is_ver'] ) {
				if ( $layout['cnt'] > 1 ) {
					$width = number_format( 100 / $layout['cnt'], 4, '.', '' );
					$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterLayoutVer>li {width:' . $width . '% !important;}' );
				}
			}
		}
		$filterName = $this->getFilterSetting( $filter, 'name', '' );
		$isSlug     = $this->getFilterSetting( $filter, 'is_slugs', false ) || ( ! $this->getFilterSetting( $filter, 'is_ids', false ) && ( 'product_tag' == $filterName || 'product_brand' == $filterName || ( strpos( $filterName, 'filter_' ) >= 0 && $this->getFilterSetting( $filter, 'id', '' ) == 'wpfAttribute' ) ) );

		$iconCollapsible = '<span class="wpfCollapsible">' . WooBeWoo_PF_Dispatcher::applyFilters( 'getIconHtml', '+', 'categories_icon', $settings ) . '</span>';
		$collapseLevel   = $this->getFilterSetting( $filter['settings'], 'f_collapse_level', false );

		$openOneByOne                = $this->getFilterSetting( $settings['settings'], 'open_one_by_one' );
		$displayOnlyChildrenCategory = $this->getFilterSetting( $settings['settings'], 'display_only_children_category' );
		$loadViaAjax                 = ( $openOneByOne && $displayOnlyChildrenCategory );

		foreach ( $filterItemList as $filterItem ) {
			if ( ! empty( $excludeIds ) && in_array( $filterItem->term_id, $excludeIds ) ) {
				continue;
			}

			if ( ! empty( $includeIds ) && ! in_array( $filterItem->term_id, $includeIds ) ) {
				continue;
			}
			if ( ! isset( $filterItem->parent ) ) {
				$filterItem->parent = 0;
			}
			$termId      = isset( $filterItem->term_id ) ? $filterItem->term_id : '';
			$style       = '';
			// 4.0.2: the name of a term or of a product author (a user's display name, which any account can set) is
			// text; only a custom label set in the admin may carry markup.
			$displayName = WooBeWoo_PF_Dispatcher::applyFilters( 'getItemDisplayName', empty( $filterItem->name_label ) ? esc_html( (string) $filterItem->name ) : $filterItem->name_label, $filterItem );

			$addAttrs = $menuMode ? ' data-link="' . esc_url( get_term_link( $termId, 'product_cat' ) ) . '"' : '';

			$hasChildren = ! empty( $filterItem->children );

			$isChild = 0 != $filterItem->parent;

			if ( 'dropdown' === $type || 'mul_dropdown' === $type ) {

				$selected = '';
				if ( is_array( $selectedElem ) && in_array( $isSlug ? $filterItem->slug : $filterItem->term_id, $selectedElem ) ) {
					$selected = 'selected';
				}

				if ( is_array( $showedTerms ) && ( empty( $showedTerms ) || ! in_array( $filterItem->term_id, $showedTerms ) ) ) {
					$style = ' display:none;';
				} elseif ( ! $hideParent || ( $isChild && ( ! $hideAllParent || ! $hasChildren ) ) ) {
					self::$leer = false;
				}

				$slug = isset( $filterItem->slug ) ? urldecode( $filterItem->slug ) : '';
				$name = isset( $filterItem->name ) ? urldecode( $filterItem->name ) : '';

				$count = isset( $filterItem->count ) ? $filterItem->count : '';
				if ( ! $allProductsFiltering ) {
					$count = isset( $countsTerms[ $termId ] ) ? $countsTerms[ $termId ] : 0;
				}

				$countHtml = $showCount ? '<span class="wpfCount">(' . $count . ')</span>' : '';
				if ( ! $hideParent || ( $isChild && ( ! $hideAllParent || ! $hasChildren ) ) ) {
					$img = '';
					if ( $showImage ) {
						$metaSlug     = $this->getTaxonomyOptionality( $filterItem->taxonomy, 'thumbnail_id' );
						$thumbnail_id = get_term_meta( $filterItem->term_id, $metaSlug, true );
						$img          = wp_get_attachment_url( $thumbnail_id );
					}
					if ( ! empty( $style ) ) {
						$this->setFilterCss( '#' . self::$blockId . ' [data-term-id="' . $termId . '"] {' . $style . '}' );
					}
					$html .=
						'<option data-term-name="' . htmlspecialchars( wp_strip_all_tags( html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) ), ENT_QUOTES, 'UTF-8', true ) .
						'" value="' . esc_attr( $termId ) .
						'" data-term-slug="' . esc_attr( $slug ) .
						'" data-count="' . (int) $count .
						'" data-term-id="' . esc_attr( $termId ) .
						'" data-slug="' . esc_attr( $slug ) .
						'" ' . $selected .
						' data-img="' . esc_url( $img ) .
						'"' . $addAttrs . '>' . $pre . wp_strip_all_tags( $displayName ) . ' ' . $countHtml . '</option>';
				}
				if ( $hasChildren && ! $loadViaAjax ) {
					$tmpPre = ( $isHierarchical && ! $hideAllParent ) ? $pre . '&nbsp;&nbsp;&nbsp;' : $pre;
					$html  .= $this->generateTaxonomyOptionsHtml( $filterItem->children, $selectedElem, $filter, false, $tmpPre, false, $includeIds, $showedTerms, $countsTerms );
				}
			} else {

				if ( is_array( $showedTerms ) && ( empty( $showedTerms ) || ! in_array( $filterItem->term_id, $showedTerms ) ) ) {
					$style .= 'display:none;';
				} elseif ( ! $hideParent || ( $isChild && ( ! $hideAllParent || ! $hasChildren ) ) ) {
					self::$leer = false;
				}

				$tagWrapper = ( 'text' !== $type && isset( $options['content_accessibility'] ) && '1' === $options['content_accessibility']['value'] ) ? 'div' : 'label';

				if ( ! $hideParent || ( $isChild && ( ! $hideAllParent || ! $hasChildren ) ) ) {

					if ( ! empty( $style ) ) {
						$this->setFilterCss( '#' . self::$blockId . ' li[data-term-id="' . $filterItem->term_id . '"] {' . $style . '}' );
					}

					$hidePageCategoryClass = ( $filterItem->term_id === $currentCategoryId ) ? ' class="hidePageCategory"' : '';
					$isBackend             = is_admin() || ( defined( 'WPF_ADMIN_PREVIEW' ) && WPF_ADMIN_PREVIEW );
					$customLabels          = get_option( 'wpf_category_custom_labels', array() );

					$html .= '<li class="editablecat" data-term-id="' . $filterItem->term_id . '" data-parent="' . $filterItem->parent . '" data-term-slug="' . esc_attr( urldecode( $filterItem->slug ) ) . '"' . $addAttrs . $hidePageCategoryClass . '>';
					$html .= "<{$tagWrapper}" . ' class="wpfLiLabel">';

					$checked = '';

					if ( is_array( $selectedElem ) && in_array( $isSlug ? $filterItem->slug : $filterItem->term_id, $selectedElem ) ) {
						$checked = 'checked';
					}

					$rand    = wp_rand( 1, 99999 );
					$checkId = 'wpfTaxonomyInputCheckbox' . $filterItem->term_id . $rand;

					$checkbox = '<span class="wpfCheckbox' . ( $isMulti ? ' wpfMulti' : '' ) . '"><input type="checkbox" id="' . $checkId . '" ' . $checked . '><label aria-label="' . esc_attr( $displayName ) . '" for="' . $checkId . '"></label></span>';
					$html    .= WooBeWoo_PF_Dispatcher::applyFilters(
						'getOneTaxonomyOptionHtml',
						$checkbox,
						array(
							'type'    => $type,
							'id'      => $checkId,
							'checked' => $checked,
						)
					);

					$html .= '<span class="wpfDisplay">';
					$img   = '';
					if ( $showImage ) {
						$metaSlug     = $this->getTaxonomyOptionality( $filterItem->taxonomy, 'thumbnail_id' );
						$thumbnail_id = get_term_meta( $filterItem->term_id, $metaSlug, true );

						$img = wp_get_attachment_image( $thumbnail_id, $imgSize, false, array( 'alt' => $displayName ) );
						$img = '<div class="wpfFilterTaxImgWrapper">' . $img . '</div>';
					}
					if ( isset( $customLabels[ $termId ] ) && isset( $filterItem->taxonomy ) && $filterItem->taxonomy == 'product_cat' ) {
						$displayName = $customLabels[ $termId ];
					}
					$displayName = '<' . $titleTag . ' class="wpfFilterTaxNameWrapper">' . $displayName . '</' . $titleTag . '>';

					$html .= '<span class="wpfValue">' . $img . $displayName . '</span>';
					if ( $isBackend && isset( $filterItem->taxonomy ) && $filterItem->taxonomy === 'product_cat' ) {
						$html .= '<span class="wpfEditCategory"
							data-term-id="' . esc_attr( $termId ) . '"
							title="' . esc_attr__( 'Edit category name', 'woo-product-filter' ) . '">
							✏️
						</span>';
					}
					if ( $showCount ) {
						$count = isset( $filterItem->count ) ? $filterItem->count : '';
						if ( ! $allProductsFiltering ) {
							$count = isset( $countsTerms[ $termId ] ) ? $countsTerms[ $termId ] : 0;
						}

						$html .= '<span class="wpfCount">(' . $count . ')</span>';
					}
					$html .= '</span>';

					if ( ( ! $collapseLevel || $itemLevel >= $collapseLevel ) && ! empty( $isCollapsible ) && $hasChildren && $isHierarchical ) {
						$html .= $iconCollapsible;
					}

					$html .= "</{$tagWrapper}>";
				}
				if ( $hasChildren ) {
					$tmpPre = ( $isHierarchical && ! $hideAllParent ) ? $pre . '&nbsp;&nbsp;&nbsp;' : $pre;
					if ( $isHierarchical && ! $hideParent ) {
						$html .= '<ul' . ( ( ( $collapseLevel && $itemLevel < $collapseLevel ) || empty( $isCollapsible ) || $hideAllParent ) ? '' : ' class="wpfHidden"' ) . '>';
					} elseif ( $isHierarchical && $hideParent && 0 != $filterItem->parent ) {
						$html .= '<ul class="wpfHideParent' . ( $hideAllParent ? ' wpfHideAllParent' : ( empty( $isCollapsible ) ? '' : ' wpfHidden' ) ) . '">';
					}
					$childrenLevel = $itemLevel + 1;
					$html         .= $this->generateTaxonomyOptionsHtml( $filterItem->children, $selectedElem, $filter, $excludeIds, $tmpPre, false, $includeIds, $showedTerms, $countsTerms, $childrenLevel );
					if ( $isHierarchical && ! $hideParent ) {
						$html .= '</ul>';
					} elseif ( $isHierarchical && $hideParent && 0 != $filterItem->parent ) {
						$html .= '</ul>';
					}
				}
				if ( ! $hideParent || ( $isChild && ( ! $hideAllParent || ! $hasChildren ) ) ) {
					$html .= '</li>';
				}
			}
		}
		$this->setLeerFilter( self::$leer );
		return $html;
	}

	/**
	 * generatePriceRangeOptionsHtml.
	 *
	 * @version 3.4.0
	 */
	private function generatePriceRangeOptionsHtml( $filter, $ranges, $layout ) {
		$html    = '';
		$options = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel( 'options' )->getAll();

		// 4.0.1: the prices from the address are numbers or nothing; they are printed back into the block.
		$minValue  = WooBeWoo_PF_Req::getVar( 'wpf_min_price' );
		$minValue  = is_numeric( $minValue ) ? (string) $minValue : '';
		$maxValue  = WooBeWoo_PF_Req::getVar( 'wpf_max_price' );
		$maxValue  = is_numeric( $maxValue ) ? (string) $maxValue : '';
		$urlRange  = $minValue . ',' . $maxValue;
		$type      = $filter['settings']['f_frontend_type'];
		$underOver = $this->getFilterSetting( $filter['settings'], 'f_under_over', false );

		if ( $underOver ) {
			$underText = $this->getFilterSetting( $filter['settings'], 'f_under_text', esc_attr__( 'Under', 'woo-product-filter' ) ) . ' ';
			$overText  = $this->getFilterSetting( $filter['settings'], 'f_over_text', esc_attr__( 'Over', 'woo-product-filter' ) ) . ' ';
		}

		if ( 'list' === $type ) {
			if ( $layout['is_ver'] ) {
				if ( $layout['cnt'] > 1 ) {
					$width = number_format( 100 / $layout['cnt'], 4, '.', '' );
					$this->setFilterCss( '#' . self::$blockId . ' .wpfFilterLayoutVer li {width:' . $width . '%;}' );
				}
			}
			$isList = true;
		} elseif ( 'dropdown' === $type ) {
			$html .= '<select aria-label="' . esc_html__( 'Price Range', 'woo-product-filter' ) . '">';

			if ( ! empty( $filter['settings']['f_dropdown_first_option_text'] ) ) {
				$html .= '<option value="" data-slug="">' . esc_html( $filter['settings']['f_dropdown_first_option_text'] ) . '</option>';
			} else {
				$html .= '<option value="" data-slug="">' . esc_html__( 'Select all', 'woo-product-filter' ) . '</option>';
			}
			$isList = false;
		} else {
			return '';
		}

		$module   = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' );
		$isCustom = true;
		if ( function_exists( 'alg_wc_currency_switcher_plugin' ) ) {
			add_filter( 'raw_woocommerce_price', array( alg_wc_currency_switcher_plugin()->core, 'change_price_by_currency' ) );
		}

		$tagWrapper = ( isset( $options['content_accessibility'] ) && '1' === $options['content_accessibility']['value'] ) ? 'div' : 'label';

		foreach ( $ranges as $range ) {
			if ( ! empty( $range['1'] ) && isset( $range['0'] ) ) {
				if ( 'i' === $range[0] && ! $underOver ) {
					$range[0] = 0;
				}
				if ( 'i' === $range[1] && ( ! $underOver || 'i' === $range[0] ) ) {
					$price    = self::$filterExistsPrices;
					$range[1] = $price->wpfMaxPrice;
				}

				// some plugin uses a different hook, use it if the standard one did not change the price
				if ( is_plugin_active( 'woocommerce-currency-switcher/index.php' ) || is_plugin_active( 'woocommerce-multicurrency/woocommerce-multicurrency.php' ) ) {
					$wc_price[0] = apply_filters( 'woocommerce_product_get_regular_price', $range[0], null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
					$wc_price[1] = apply_filters( 'woocommerce_product_get_regular_price', $range[1], null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				} else {
					$wc_price = $range;
				}

				$priceRange      = ( 'i' === $wc_price[0] ? $underText . wc_price( $wc_price[1] + 0.01 ) : ( 'i' === $wc_price[1] ? $overText . wc_price( $wc_price[0] - 0.01 ) : wc_price( $wc_price[0] ) . ' - ' . wc_price( $wc_price[1] ) ) );
				$priceRangeLabel = ( 'i' === $wc_price[0] ? $wc_price[1] + 0.01 : ( 'i' === $wc_price[1] ? $wc_price[0] - 0.01 : $wc_price[0] . ' - ' . $wc_price[1] ) );
				$dataRange       = ( 'i' === $range[0] ? '' : $module->getCurrencyPrice( $range[0] ) ) . ',' . ( 'i' === $range[1] ? '' : $module->getCurrencyPrice( $range[1] ) );
				$selected        = ( $dataRange === $urlRange );

				if ( $isList ) {
					$html   .= '<li data-range="' . $dataRange . '"><' . $tagWrapper . ' class="wpfLiLabel">';
					$checkId = 'wpfPriceRangeCheckbox' . wp_rand( 1, 99999 );
					$html   .= '<span class="wpfCheckbox"><input type="checkbox" aria-label="' . esc_html__( 'Price Range', 'woo-product-filter' ) . '" id="' . $checkId . '"' . ( $selected ? ' checked' : '' ) . '><label aria-label="' . esc_attr( $priceRangeLabel ) . '" for="' . $checkId . '"></label></span>';
					$html   .= '<span class="wpfDisplay"><span class="wpfValue">' . $priceRange . '</span></span>';
					$html   .= '</' . $tagWrapper . '></li>';
					if ( $selected ) {
						$isCustom = false;
					}
				} else {
					$html .= '<option data-range="' . $dataRange . '"' . ( $selected ? ' selected' : '' ) . '>' . $priceRange . '</option>';
				}
			}
		}
		if ( function_exists( 'alg_wc_currency_switcher_plugin' ) ) {
			remove_filter( 'raw_woocommerce_price', array( alg_wc_currency_switcher_plugin()->core, 'change_price_by_currency' ) );
		}
		if ( $isList ) {
			if ( $this->getFilterSetting( $filter['settings'], 'f_custom_fields', false ) ) {
				$customText = $this->getFilterSetting( $filter['settings'], 'f_custom_text', esc_attr__( 'Custom', 'woo-product-filter' ) ) . ' ';
				$selected   = ( $isCustom && ( ',' != $urlRange ) );
				$checkId    = 'wpfPriceRangeCheckbox' . wp_rand( 1, 99999 );
				$html      .= '<li data-range="' . ( $selected ? $urlRange : '' ) . '"><' . $tagWrapper . ' class="wpfLiLabel">';
				$html      .= '<span class="wpfCheckbox wpfPriceCheckboxCustom"><input type="checkbox" id="' . $checkId . '"' . ( $selected ? ' checked' : '' ) . '><label aria-label="' . esc_attr( $customText ) . '" for="' . $checkId . '"></label></span>';
				$html      .= '<span class="wpfDisplay"><span class="wpfValue">' . $customText . '</span></span>';
				$html      .= '<span class="wpfPriceRangeCustom"><input class="passiveFilter" type="text" name="wpf_custom_min" value="' . ( $selected ? esc_attr( $minValue ) : '' ) . '" aria-label="' . esc_html__( 'Minimum Price', 'woo-product-filter' ) . '"> - <input class="passiveFilter" type="text" name="wpf_custom_max"  value="' . ( $selected ? esc_attr( $maxValue ) : '' ) . '" aria-label="' . esc_html__( 'Maximum Price', 'woo-product-filter' ) . '"><i class="fa fa-chevron-right"></i></span>';
				$html      .= '</' . $tagWrapper . '></li>';
			}
		} else {
			$html .= '</select>';
		}

		return $html;
	}

	/**
	 * generateLoaderHtml.
	 *
	 * @version 3.3.0
	 */
	private function generateLoaderHtml( $filterId, $settings ) {
		$settings     = $this->getFilterSetting( $settings, 'settings', array() );
		$colorPreview = $this->getFilterSetting( $settings, 'filter_loader_icon_color', 'black' );
		$iconName     = $this->getFilterSetting( $settings, 'filter_loader_icon_name', 'default' );
		$iconNumber   = $this->getFilterSetting( $settings, 'filter_loader_icon_number', '0' );
		$iconName = apply_filters( 'woobewoo_pf_icon_name', 'default', $iconName );

		$htmlPreview = '<div class="wpfPreview wpfPreviewLoader wpfHidden">';
		if ( 'custom' === $iconName ) {
			$settings['is_overlay'] = false;
			$htmlPreview            = WooBeWoo_PF_Dispatcher::applyFilters( 'getCustomLoaderHtml', $htmlPreview, $settings );
		} elseif ( 'spinner' === $iconName || 'default' === $iconName ) {
			$htmlPreview .= '<div class="woobewoo-filter-loader spinner" ></div>';
		} else {
			$this->setFilterCss( '.wpfPreviewLoader .woobewoo-filter-loader {color: ' . $colorPreview . ';}' );
			$htmlPreview .= '<div class="woobewoo-filter-loader la-' . $iconName . ' la-2x">';
			for ( $i = 1; $i <= $iconNumber; $i++ ) {
				$htmlPreview .= '<div></div>';
			}
			$htmlPreview .= '</div>';
		}
		$htmlPreview .= '</div>';
		return $htmlPreview;
	}

	public function wpfGetPageId() {
		global $wp_query, $post;
		$page_id = false;
		if ( is_home() && get_option( 'page_for_posts' ) ) {
			$page_id = get_option( 'page_for_posts' );
		} elseif ( is_front_page() && get_option( 'page_on_front' ) ) {
			$page_id = get_option( 'page_on_front' );
		} elseif ( function_exists( 'is_shop' ) && is_shop() && get_option( 'woocommerce_shop_page_id' ) != '' ) {
				$page_id = get_option( 'woocommerce_shop_page_id' );
		} elseif ( function_exists( 'is_cart' ) && is_cart() && get_option( 'woocommerce_cart_page_id' ) != '' ) {
				$page_id = get_option( 'woocommerce_cart_page_id' );
		} elseif ( function_exists( 'is_checkout' ) && is_checkout() && get_option( 'woocommerce_checkout_page_id' ) != '' ) {
				$page_id = get_option( 'woocommerce_checkout_page_id' );
		} elseif ( function_exists( 'is_account_page' ) && is_account_page() && get_option( 'woocommerce_myaccount_page_id' ) != '' ) {
				$page_id = get_option( 'woocommerce_myaccount_page_id' );
		} elseif ( $wp_query && ! empty( $wp_query->queried_object ) && ! empty( $wp_query->queried_object->ID ) ) {
				$page_id = $wp_query->queried_object->ID;
		} elseif ( ! empty( $post->ID ) ) {
				$page_id = $post->ID;
		}
		return $page_id;
	}

	/**
	 * wpfCurrentLocation.
	 *
	 * @version 3.1.8
	 */
	public function wpfCurrentLocation() {
		if ( empty( $_SERVER['HTTP_HOST'] ) ) {
			return '';
		}
		if ( ( isset( $_SERVER['HTTPS'] ) &&
			( ( 'on' == $_SERVER['HTTPS'] ) || ( 1 == $_SERVER['HTTPS'] ) ) ) ||
			( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) &&
			( 'https' == $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) ) {
			$protocol = 'https://';
		} else {
			$protocol = 'http://';
		}
		$uri_parts = explode(
			'?',
			(
				empty( $_SERVER['REQUEST_URI'] )
				? ''
				: sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			),
			2
		);
		return $protocol . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) . $uri_parts[0];
	}

	protected function getCatsByGetVar( $getVars, $slugs = true ) {
		$cats = array();
		foreach ( $getVars as $getVar => $items ) {
			if ( strpos( $getVar, 'wpf_filter_cat' ) !== false ) {
				$ids = explode( '|', $items );
				if ( count( $ids ) <= 1 ) {
					$ids = explode( ',', $items );
				}
				if ( $slugs ) {
					$cats = array_merge(
						$cats,
						array_map(
							function ( $id ) {
								return get_term_by( 'id', $id, 'product_cat', 'ARRAY_A' )['slug'];
							},
							$ids
						)
					);
				} else {
					$cats = array_merge( $cats, $ids );
				}
			}
		}

		return $cats;
	}

	protected function existGetVarLike( $getVars, $field ) {
		foreach ( $getVars as $getVar => $items ) {
			if ( strpos( $getVar, $field ) !== false ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolve post type product taxonomies dependency with standard product_cat.
	 *
	 * @param string $taxonomySlug
	 * @param string $metaSlug
	 *
	 * @return mix
	 */
	public function getTaxonomyOptionality( $taxonomySlug, $metaSlug ) {
		$meta_value = '';

		if ( 'product_cat' == $taxonomySlug ) {
			$meta_value = $metaSlug;
		} elseif ( ! empty( $this->taxonomyOptionality[ $taxonomySlug ][ $metaSlug ] ) ) {
				$meta_value = $this->taxonomyOptionality[ $taxonomySlug ][ $metaSlug ];
		}

		return $meta_value;
	}

	/**
	 * Resolve deprecated settings optionality.
	 *
	 * @param string $settings
	 *
	 * @return string
	 */
	public function resolveDepricatedOptionality( $orderTab ) {
		$orderTab = json_decode( $orderTab );

		if ( is_array( $orderTab ) ) {
			foreach ( $orderTab as $key => $tab ) {
				if ( empty( $tab->settings->f_enable_title_mobile ) && ! empty( $tab->settings->f_enable_title ) ) {
					$orderTab[ $key ]->settings->f_enable_title_mobile = $tab->settings->f_enable_title;
				}
			}
		}

		return json_encode( $orderTab );
	}

	/**
	 * Get filter settings with mobile breakpoint value.
	 *
	 * @param array $settings
	 *
	 * @return string
	 */
	public function getMobileBreakpointValue( $filterSettings ) {
		$mobileBreakpointWidth = '';

		$isMobileBreakpointWidth =
			$this->getFilterSetting(
				$filterSettings,
				'desctop_mobile_breakpoint_switcher',
				false
			);

		if ( $isMobileBreakpointWidth ) {
			$mobileBreakpointWidth =
				$this->getFilterSetting(
					$filterSettings,
					'desctop_mobile_breakpoint_width',
					''
				);
		}

		return $mobileBreakpointWidth;
	}

	/**
	 * Find if we need include children in taxonomy.
	 *
	 * @param bool   $isHideChild
	 * @param bool   $isExtendParentFiltering
	 * @param string $type
	 *
	 * @return bool
	 */
	public function findTaxonomyIncludeChildrenStatus( $isHideChild, $isExtendParentFiltering, $type ) {
		$typeWIthotHierarchyList = array(
			'mul_dropdown',
			'multi',
			'buttons',
			'text',
		);

		$typeWithExtendParametrFilteringOption = array(
			'list',
			'dropdown',
		);

		if ( ! $isHideChild && in_array( $type, $typeWIthotHierarchyList ) ) {
			$isIncludeChildren = false;
		} else {
			$isIncludeChildren = true;
		}

		if ( in_array( $type, $typeWithExtendParametrFilteringOption ) ) {
			$isIncludeChildren = $isExtendParentFiltering;
		}

		return $isIncludeChildren;
	}

	/**
	 * renderSelectedFiltersHtml.
	 *
	 * @version 3.3.0
	 */
	public function renderSelectedFiltersHtml( $params ) {
		$id = isset( $params['id'] ) ? absint( $params['id'] ) : 0;
		if ( ! $id ) {
			return false;
		}

		$filter = $this->getModel( 'woofilters' )->getById( $id );
		if ( ! $filter ) {
			return false;
		}

		$settings        = woobewoo_pf_decode_settings( $filter['setting_data'] )['settings'];
		$isDisplayParams = $this->getFilterSetting( $settings, 'display_selected_params', false );

		return $isDisplayParams ? '<div class="wpfSelectedParameters wpfHidden" data-filter="' . $id . '"></div>' : '';
	}

	public function getChildrenOfIncludedCategories( $taxonomy, $categoryIds ) {
		$output = array();
		foreach ( $categoryIds as $categoryId ) {
			$terms = get_term_children( $categoryId, $taxonomy ); // this function is faster
			if ( ! empty( $terms ) ) {
				$output = array_merge( $output, $terms );
			}
		}

		return array_merge( $categoryIds, $output );
	}

	/**
	 * Get pagination base structure.
	 *
	 * @version 3.1.8
	 *
	 * @return array
	 */
	public function getPaginationBase() {
		$paginationBase = array();
		$isShortcode    = false;

		global $post;
		if ( ! empty( $post->post_content ) ) {
			$wcShortcodes = array(
				'products',
				'recent_products',
				'sale_products',
				'best_selling_products',
				'top_rated_products',
				'featured_products',
			);
			foreach ( $wcShortcodes as $shortcode ) {
				if ( has_shortcode( $post->post_content, $shortcode ) ) {
					$isShortcode = true;
					break;
				}
			}
		}

		/**
		 * Plugin compatibility.
		 *
		 * @link https://www.elegantthemes.com/gallery/divi/
		 */
		$theme = wp_get_theme();
		if ( 'Divi' == $theme->name || 'Divi' == $theme->parent_theme ) {
			if ( ! empty( $post->post_content ) && strpos( $post->post_content, 'wp:divi/placeholder' ) !== false ) {
				$paginationBase['base'] = 'product-page';
				$paginationBase['type'] = 'shortcode';
				return $paginationBase;
			}
		}

		if ( $isShortcode ) {
			$paginationBase['base'] = 'product-page';
			$paginationBase['type'] = 'shortcode';
			return $paginationBase;
		} else {
			$base = get_pagenum_link( 999999999, false );
		}

		// pagination in a main url structure like /page/999999999/
		if ( strpos( $base, '/999999999' ) !== false ) {
			$queryUrlList = explode( '/', $base );

			for ( $i = 0; $i < count( $queryUrlList ); $i++ ) {
				if ( strpos( $queryUrlList[ $i ], '999999999' ) !== false ) {
					$paginationBase['type'] = 'url';
					$paginationBase['base'] = $queryUrlList[ $i - 1 ];
				}
			}
			// pagination in a query url structure like &paged=999999999
		} else {
			$queryUrl     = wp_parse_url( $base, PHP_URL_QUERY );
			$queryUrlList = explode( '&', $queryUrl );

			foreach ( $queryUrlList as $query ) {
				if ( strpos( $query, '999999999' ) !== false ) {
					$queryDelimiter         = explode( '=', $query );
					$paginationBase['base'] = $queryDelimiter[0];
					$paginationBase['type'] = 'query';
				}
			}
		}

		return $paginationBase;
	}

	/**
	 * Set filter id.
	 *
	 * @version 3.1.8
	 */
	public function setFilterId() {
		return ' id="' . self::$blockId . '" data-order-key="' . self::$filterOrderKey . '" ';
	}

	/**
	 * Set filter common data attributes.
	 *
	 * @version 3.4.0
	 *
	 * @param array  $filter
	 * @param string $filterName
	 * @param string $displayType
	 * @param string $filterSlug
	 *
	 * @return void
	 */
	public function setCommonFitlerDataAttr( $filter, $filterName, $displayType, $filterSlug = '' ) {
		$filerList         = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getModel( 'woofilters' )->getAllFilters();
		$filterSlug        = $filterSlug ? $filterSlug : $filerList[ $filter['id'] ]['slug'];
		$filterContentType = $filerList[ $filter['id'] ]['content_type'];

		return ' data-filter-type="' . esc_attr( $filter['id'] ) . '"' .
			' data-get-attribute="' . esc_attr( $filterName ) . '"' .
			( $displayType ? ' data-display-type="' . esc_attr( $displayType ) . '"' : '' ) .
			( $filterContentType ? ' data-content-type="' . esc_attr( $filterContentType ) . '"' : '' ) .
			( $filterSlug ? ' data-slug="' . esc_attr( $filterSlug ) . '"' : '' ) .
			( empty( $filter['uniqId'] ) ? '' : ' data-uniq-id="' . esc_attr( $filter['uniqId'] ) . '"' );
	}

	/**
	 * getFilterUrlData.
	 *
	 * @version 3.4.0
	 */
	public function getFilterUrlData( $filterName, $defFilterName = '' ) {
		$data = WooBeWoo_PF_Req::getVar( $filterName );
		if ( is_null( $data ) ) {
			preg_match( '/(filter_cat|filter_pwb|product_tag|wpf_filter_cat|wpf_filter_pwb).*/', $filterName, $matches );
			if ( isset( $matches[1] ) ) {
				$data = WooBeWoo_PF_Req::getFilterRedirect( $matches[1] );
			}
		}
		if ( empty( $data ) || is_null( $data ) ) {
			$data = WooBeWoo_PF_Dispatcher::applyFilters( 'getFilterDefault', $data, empty( $defFilterName ) ? $filterName : $defFilterName );
		}
		return $data;
	}

	/**
	 * getMultiSelectHtml.
	 *
	 * @version 3.1.8
	 */
	public function getMultiSelectHtml( $htmlOpt, $settings ) {
		$search         = array(
			'show'        => $this->getFilterSetting( $settings, 'f_dropdown_search', 0 ),
			'placeholder' => $this->getFilterSetting( $settings, 'f_dropdown_search_text', 'Search' ),
		);
		$singleSelect   = ( $this->getFilterSetting( $settings, 'f_single_select', false ) ) ? 'data-single-select' : '';
		$hideCheckboxes = ( $this->getFilterSetting( $settings, 'f_hide_checkboxes', false ) ) ? 'data-hide-checkboxes' : '';

		return '<select class="needsclick" multiple data-placeholder="' . esc_attr( $this->getFilterSetting( $settings, 'f_dropdown_first_option_text', __( 'Select all', 'woo-product-filter' ) ) ) . '"
				data-search="' . esc_attr( json_encode( $search, JSON_UNESCAPED_UNICODE ) ) . '" ' . $singleSelect . ' ' . $hideCheckboxes . '>' . $htmlOpt . '</select>';
	}

	/**
	 * getRealDropdownLabel.
	 *
	 * @version 2.8.6
	 * @since   2.8.6
	 */
	protected function getRealDropdownLabel( $settings, $default ) {
		$dropdownLabel = $this->getFilterSetting( $settings, 'f_title', '' );
		if ( ! $dropdownLabel ) {
			$dropdownLabel = $this->getFilterSetting( $settings, 'f_dropdown_first_option_text', $default );
		}

		return $dropdownLabel;
	}
}
