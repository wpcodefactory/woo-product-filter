<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Setup_View Class
 *
 * @version 4.0.0
 * @since   4.0.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Setup_View extends WooBeWoo_PF_View {

	/**
	 * The Setup tab: wizard frame, data for the JS, assets.
	 */
	public function getTabContent() {
		$module  = $this->getModule();
		$model   = $this->getModel();
		$modPath = $module->getModPath();

		WooBeWoo_PF_Frame::_()->addStyle( 'woobewoo-pf-admin-setup', $modPath . 'css/admin.setup.css', array( 'woobewoo-pf-wbw-admin' ) );
		WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-wbw-preview', WooBeWoo_PF_Frame::_()->getModule( 'templates' )->getModPath() . 'js/wbw-preview.js', array(), false, true );
		WooBeWoo_PF_Frame::_()->addScript( 'woobewoo-pf-admin-setup', $modPath . 'js/admin.setup.js', array( 'woobewoo-pf-wbw-preview' ), false, true );

		$scan        = $model->getScan();
		$environment = $model->detectEnvironment();
		$styles      = $model->getStyles();
		$benchmarks  = $model->getBenchmarks();
		$types       = array();
		foreach ( $benchmarks as $key => $b ) {
			$types[ $key ] = $b['label'];
		}
		$speed  = WooBeWoo_PF_Frame::_()->getModule( 'speed' );
		$health = $speed ? $speed->indexHealth() : array();
		$opts   = WooBeWoo_PF_Frame::_()->getModule( 'options' );
		$data   = array(
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( 'woobewoo-pf-save-nonce' ),
			'shopUrl'        => $model->getShopUrl(),
			'filtersUrl'     => $opts->getTabUrl( 'woofilters' ),
			'speedUrl'       => $opts->getTabUrl( 'speed' ),
			'scan'           => $scan ? $this->publicScan( $scan ) : null,
			'suggestions'    => $scan ? $model->buildSuggestions( $scan ) : null,
			'attrsWorth'     => $scan ? $model->countAttributesWorthFilter( $scan ) : 0,
			'progress'       => $model->getScanProgress(),
			'environment'    => $environment,
			'styles'         => $styles,
			'types'          => $types,
			'colours'        => $model->getThemeColours(),
			'hasFilters'     => $module->countFilters(),
			// 4.1.3: the names in use, so the suggested name ("Shop filter 2") is not one of them.
			'filterTitles'   => array_map( 'strval', (array) WooBeWoo_PF_Db::get( 'SELECT title FROM `@__filters`', 'col' ) ),
			'isPro'          => (bool) WooBeWoo_PF_Frame::_()->isPro(),
			'pro'            => $this->proLine(),
			'health'         => $health,
			'classicMode'    => is_callable( array( 'WooBeWoo_PF_Frontend4', 'classic_mode' ) ) && WooBeWoo_PF_Frontend4::classic_mode(),
			'firstWeekDate'  => date_i18n( 'j F', time() + 7 * DAY_IN_SECONDS ),
			'builderExists'  => (bool) WooBeWoo_PF_Frame::_()->getModule( 'woofilters' ),
			'addProductUrl'  => admin_url( 'post-new.php?post_type=product' ),
			'comingSoon'     => $model->isComingSoon(),
			// 4.1.4: the Chips and Swatches looks, the phone drawer and the picked chips are Pro again (as before 4.0).
			'isPro'          => (bool) WooBeWoo_PF_Frame::_()->isPro(),
			'i18n'           => array(
				'scanning'      => __( 'Looking at your products…', 'woo-product-filter' ),
				'scanFailed'    => __( 'The scan did not finish. Try again.', 'woo-product-filter' ),
				'scanReason'    => __( 'What the server said:', 'woo-product-filter' ),
				/* translators: %s: HTTP status code */
				'scanNotJson'   => __( 'The server answered with a page instead of data (HTTP %s). The first 200 characters:', 'woo-product-filter' ),
				'scanNoData'    => __( 'The server answered, but without scan data.', 'woo-product-filter' ),
				'scanNetwork'   => __( 'The request did not reach the server (network error or blocked by a security plugin).', 'woo-product-filter' ),
				'noProducts'    => __( 'Add products first', 'woo-product-filter' ),
				'noProductsP'   => __( 'There are no published products yet, so there is nothing to scan. Add a few products, then come back and we will build a filter for them.', 'woo-product-filter' ),
				'addProduct'    => __( 'Add a product', 'woo-product-filter' ),
				'checkAgain'    => __( 'Check again', 'woo-product-filter' ),
				'tryAgain'      => __( 'Try again', 'woo-product-filter' ),
				/* translators: 1: products scanned so far, 2: total products */
				'scanProgress'  => __( '%1$s of %2$s products', 'woo-product-filter' ),
				'error'         => __( 'Something went wrong. Try again.', 'woo-product-filter' ),
				'previewPlaced' => __( 'Your shop page does not show filters by itself, so the preview placed this one above the products. To show it on the live shop, add its shortcode to that page.', 'woo-product-filter' ),
			),
			// Wizard words for admin.setup.js (tr() there), keyed by the English text.
			'l10n'           => array(
				'Use this filter' => __( 'Use this filter', 'woo-product-filter' ),
				'Next: how should they look' => __( 'Next: how should they look', 'woo-product-filter' ),
				'Next: on a phone' => __( 'Next: on a phone', 'woo-product-filter' ),
				'Next: where it goes' => __( 'Next: where it goes', 'woo-product-filter' ),
				'Next: speed and SEO' => __( 'Next: speed and SEO', 'woo-product-filter' ),
				'Next: publish' => __( 'Next: publish', 'woo-product-filter' ),
				'Publish to my shop' => __( 'Publish to my shop', 'woo-product-filter' ),
				/* translators: Default text of the filter button on phones. */
				'Filters' => __( 'Filters', 'woo-product-filter' ),
				'Back' => __( 'Back', 'woo-product-filter' ),
				'Build my own' => __( 'Build my own', 'woo-product-filter' ),
				/* translators: Kind of store, used in "a general store". */
				'general' => __( 'general', 'woo-product-filter' ),
				/* translators: Used in place of the theme name when it is not known. */
				'your theme' => __( 'your theme', 'woo-product-filter' ),
				'Step 1 of 7 · We did the homework' => __( 'Step 1 of 7 · We did the homework', 'woo-product-filter' ),
				'Step 1 of 7' => __( 'Step 1 of 7', 'woo-product-filter' ),
				'Shop filter' => __( 'Shop filter', 'woo-product-filter' ),
				/* translators: %s: a number (2, 3…), the suggested filter name when "Shop filter" is taken. */
				'Shop filter %s' => __( 'Shop filter %s', 'woo-product-filter' ),
				/* translators: %s: theme name. */
				'Theme: %s, checking the product grid…' => __( 'Theme: %s, checking the product grid…', 'woo-product-filter' ),
				/* translators: %s: theme name. */
				'Theme: %s, product grid found' => __( 'Theme: %s, product grid found', 'woo-product-filter' ),
				/* translators: %s: theme name. */
				'Theme: %s, store in coming soon mode, grid check skipped' => __( 'Theme: %s, store in coming soon mode, grid check skipped', 'woo-product-filter' ),
				/* translators: %s: theme name. */
				'Theme: %s, product grid not found yet' => __( 'Theme: %s, product grid not found yet', 'woo-product-filter' ),
				'Checking your shop page for the product grid…' => __( 'Checking your shop page for the product grid…', 'woo-product-filter' ),
				/* translators: 1: CSS selector of the product grid, 2: theme name. */
				'Your product grid was found: %1$s on %2$s.' => __( 'Your product grid was found: %1$s on %2$s.', 'woo-product-filter' ),
				/* translators: %s: page builder names, comma separated (e.g. Elementor, Divi). */
				'%s present.' => __( '%s present.', 'woo-product-filter' ),
				'No conflicts.' => __( 'No conflicts.', 'woo-product-filter' ),
				'Your store is in coming soon mode, so we could not check the product grid. The usual selector is set; run the check again once the store is live.' => __( 'Your store is in coming soon mode, so we could not check the product grid. The usual selector is set; run the check again once the store is live.', 'woo-product-filter' ),
				'We could not find the product grid. Paste the selector of your product list below and run the check again.' => __( 'We could not find the product grid. Paste the selector of your product list below and run the check again.', 'woo-product-filter' ),
				'Your real shop page · live' => __( 'Your real shop page · live', 'woo-product-filter' ),
				'This is your shop with real products. Nothing is published yet.' => __( 'This is your shop with real products. Nothing is published yet.', 'woo-product-filter' ),
				'The preview changes as you switch filters on and off.' => __( 'The preview changes as you switch filters on and off.', 'woo-product-filter' ),
				/* translators: %s: style name (e.g. Clean). */
				'Your real shop page · %s style' => __( 'Your real shop page · %s style', 'woo-product-filter' ),
				'Pick a card and the preview changes.' => __( 'Pick a card and the preview changes.', 'woo-product-filter' ),
				'Your real shop page · phone' => __( 'Your real shop page · phone', 'woo-product-filter' ),
				/* translators: %s: text on the filter button on phones (e.g. Filters). */
				'When the drawer is closed, a "%s (2)" button floats at the bottom.' => __( 'When the drawer is closed, a "%s (2)" button floats at the bottom.', 'woo-product-filter' ),
				'On a phone, the blocks stack under each other.' => __( 'On a phone, the blocks stack under each other.', 'woo-product-filter' ),
				'The preview shows the filter in the spot you pick.' => __( 'The preview shows the filter in the spot you pick.', 'woo-product-filter' ),
				'These switches do not change the look. They change speed and what Google sees.' => __( 'These switches do not change the look. They change speed and what Google sees.', 'woo-product-filter' ),
				'Published. The preview shows how it looks once you place it. Your shop page is unchanged.' => __( 'Published. The preview shows how it looks once you place it. Your shop page is unchanged.', 'woo-product-filter' ),
				'This is the draft. It shows only where you paste its shortcode or add its block.' => __( 'This is the draft. It shows only where you paste its shortcode or add its block.', 'woo-product-filter' ),
				'Published. This is the live filter.' => __( 'Published. This is the live filter.', 'woo-product-filter' ),
				'This is your shop with the draft. Publish puts it live.' => __( 'This is your shop with the draft. Publish puts it live.', 'woo-product-filter' ),
				/* translators: 1: number of products, 2: kind of store (e.g. fashion). */
				'We looked at your %1$s products. Here is a filter built for a %2$s store.' => __( 'We looked at your %1$s products. Here is a filter built for a %2$s store.', 'woo-product-filter' ),
				/* translators: %s: kind of store (e.g. fashion). */
				'We counted your sizes, colours, brands and prices, and compared them with what %s stores usually use. You can change anything later.' => __( 'We counted your sizes, colours, brands and prices, and compared them with what %s stores usually use. You can change anything later.', 'woo-product-filter' ),
				'What we found' => __( 'What we found', 'woo-product-filter' ),
				/* translators: %s: number of variations. Shown under the number of products. */
				'products, %s variations' => __( 'products, %s variations', 'woo-product-filter' ),
				/* translators: Shown under a number. */
				'attributes worth a filter' => __( 'attributes worth a filter', 'woo-product-filter' ),
				/* translators: %s: kind of store (e.g. fashion). Shown under a percentage. */
				'sure it is a %s store' => __( 'sure it is a %s store', 'woo-product-filter' ),
				/* translators: %s: page builder names, comma separated (e.g. Elementor, Divi). */
				'%s present' => __( '%s present', 'woo-product-filter' ),
				/* translators: %s: number of filters (1). */
				'%s filter already placed' => __( '%s filter already placed', 'woo-product-filter' ),
				/* translators: %s: number of filters. */
				'%s filters already placed' => __( '%s filters already placed', 'woo-product-filter' ),
				'No filter placed yet' => __( 'No filter placed yet', 'woo-product-filter' ),
				'Core Product Filters block is also placed' => __( 'Core Product Filters block is also placed', 'woo-product-filter' ),
				/* translators: %s: kind of store (e.g. fashion). */
				'Not a %s store?' => __( 'Not a %s store?', 'woo-product-filter' ),
				'Kind of store' => __( 'Kind of store', 'woo-product-filter' ),
				'Pick another kind' => __( 'Pick another kind', 'woo-product-filter' ),
				'Classic mode is on, so this filter runs the classic 3.x engine, like your other filters. You can turn Classic mode off on the Filters screen.' => __( 'Classic mode is on, so this filter runs the classic 3.x engine, like your other filters. You can turn Classic mode off on the Filters screen.', 'woo-product-filter' ),
				'Nothing goes live until step 7.' => __( 'Nothing goes live until step 7.', 'woo-product-filter' ),
				'Step 2 of 7 · One question' => __( 'Step 2 of 7 · One question', 'woo-product-filter' ),
				'Which filters do you want?' => __( 'Which filters do you want?', 'woo-product-filter' ),
				/* translators: %s: kind of store (e.g. fashion). */
				'We switched on the ones %s stores usually show. Each card says why, what to watch out for, and how many of your products have the value.' => __( 'We switched on the ones %s stores usually show. Each card says why, what to watch out for, and how many of your products have the value.', 'woo-product-filter' ),
				/* translators: %s: kind of store (e.g. fashion). */
				'The percent on a card is what is typical for %s stores, a starting value. It is not measured on your store.' => __( 'The percent on a card is what is typical for %s stores, a starting value. It is not measured on your store.', 'woo-product-filter' ),
				'Needs Pro' => __( 'Needs Pro', 'woo-product-filter' ),
				'Every product has a price' => __( 'Every product has a price', 'woo-product-filter' ),
				/* translators: 1: number of products with a price, 2: number of products. */
				'%1$s of %2$s have a price' => __( '%1$s of %2$s have a price', 'woo-product-filter' ),
				/* translators: %s: number of products. */
				'%s products are on sale' => __( '%s products are on sale', 'woo-product-filter' ),
				/* translators: %s: number of products. */
				'%s products are out of stock' => __( '%s products are out of stock', 'woo-product-filter' ),
				/* translators: 1: number of products with reviews, 2: number of products. */
				'%1$s of %2$s have reviews' => __( '%1$s of %2$s have reviews', 'woo-product-filter' ),
				/* translators: 1: number of products with a tag, 2: number of products. */
				'%1$s of %2$s have a tag' => __( '%1$s of %2$s have a tag', 'woo-product-filter' ),
				/* translators: 1: number of products with a category, 2: number of products. */
				'%1$s of %2$s have a category' => __( '%1$s of %2$s have a category', 'woo-product-filter' ),
				/* translators: 1: number of products with the value, 2: number of products, 3: attribute name in lower case (e.g. size). */
				'%1$s of %2$s have a %3$s' => __( '%1$s of %2$s have a %3$s', 'woo-product-filter' ),
				/* translators: 1: kind of store (e.g. fashion), 2: a percentage (e.g. 80%). */
				'Typical for %1$s stores (%2$s)' => __( 'Typical for %1$s stores (%2$s)', 'woo-product-filter' ),
				'Found in your products' => __( 'Found in your products', 'woo-product-filter' ),
				/* translators: %s: filter name (e.g. Price). */
				'Switch off %s' => __( 'Switch off %s', 'woo-product-filter' ),
				/* translators: %s: filter name (e.g. Price). */
				'Switch on %s' => __( 'Switch on %s', 'woo-product-filter' ),
				'Why:' => __( 'Why:', 'woo-product-filter' ),
				'Watch out:' => __( 'Watch out:', 'woo-product-filter' ),
				'Fast, uses the index' => __( 'Fast, uses the index', 'woo-product-filter' ),
				'Fast' => __( 'Fast', 'woo-product-filter' ),
				/* translators: 1: number of filters switched on, 2: number of filters. */
				'%1$s of %2$s filters on' => __( '%1$s of %2$s filters on', 'woo-product-filter' ),
				/* translators: Sample label in the small picture of a filter style. */
				'Size' => __( 'Size', 'woo-product-filter' ),
				/* translators: Sample label in the small picture of a filter style. */
				'Red' => __( 'Red', 'woo-product-filter' ),
				/* translators: Sample label in the small picture of a filter style. */
				'Under $120' => __( 'Under $120', 'woo-product-filter' ),
				/* translators: Sample label in the small picture of a filter style. */
				'Colour' => __( 'Colour', 'woo-product-filter' ),
				/* translators: Sample label in the small picture of a filter style. */
				'Price' => __( 'Price', 'woo-product-filter' ),
				'Lists with a tick box and a count. Calm, works everywhere.' => __( 'Lists with a tick box and a count. Calm, works everywhere.', 'woo-product-filter' ),
				'Round buttons you tap. Great on phones.' => __( 'Round buttons you tap. Great on phones.', 'woo-product-filter' ),
				'Colours as colours, sizes as squares. Shoppers recognise, not read.' => __( 'Colours as colours, sizes as squares. Shoppers recognise, not read.', 'woo-product-filter' ),
				'Dropdowns in one row. Saves space above the products.' => __( 'Dropdowns in one row. Saves space above the products.', 'woo-product-filter' ),
				'Step 3 of 7 · Pick a picture, not a name' => __( 'Step 3 of 7 · Pick a picture, not a name', 'woo-product-filter' ),
				'How should the filter look?' => __( 'How should the filter look?', 'woo-product-filter' ),
				'Colours come from your theme. Pick the shape. You can fine tune every part later in the builder.' => __( 'Colours come from your theme. Pick the shape. You can fine tune every part later in the builder.', 'woo-product-filter' ),
				'Style' => __( 'Style', 'woo-product-filter' ),
				'Pro' => __( 'Pro', 'woo-product-filter' ),
				'Picked' => __( 'Picked', 'woo-product-filter' ),
				'Colours from your theme' => __( 'Colours from your theme', 'woo-product-filter' ),
				'Detected theme colours' => __( 'Detected theme colours', 'woo-product-filter' ),
				/* translators: %s: theme name. */
				'Read from %s. Change them later in Look.' => __( 'Read from %s. Change them later in Look.', 'woo-product-filter' ),
				'Step 4 of 7 · 7 of 10 shoppers are on a phone' => __( 'Step 4 of 7 · 7 of 10 shoppers are on a phone', 'woo-product-filter' ),
				'The phone drawer with its "Filters" button and the picked values as chips are part of Pro.' => __( 'The phone drawer with its "Filters" button and the picked values as chips are part of Pro.', 'woo-product-filter' ),
				'Remember the last filters' => __( 'Remember the last filters', 'woo-product-filter' ),
				'Next visit: "You filtered by size 42 last time. Use it again?" Saved on the shopper\'s phone only.' => __( 'Next visit: "You filtered by size 42 last time. Use it again?" Saved on the shopper\'s phone only.', 'woo-product-filter' ),
				'On a phone, the filter opens as a drawer.' => __( 'On a phone, the filter opens as a drawer.', 'woo-product-filter' ),
				'A button stays at the bottom of the screen. Tap it, pick, see the count, tap "Show results". It is on for every new filter.' => __( 'A button stays at the bottom of the screen. Tap it, pick, see the count, tap "Show results". It is on for every new filter.', 'woo-product-filter' ),
				'Open as a drawer on phones' => __( 'Open as a drawer on phones', 'woo-product-filter' ),
				'Under 768px wide. Desktop keeps the sidebar.' => __( 'Under 768px wide. Desktop keeps the sidebar.', 'woo-product-filter' ),
				'The button says' => __( 'The button says', 'woo-product-filter' ),
				'Show the count on the button' => __( 'Show the count on the button', 'woo-product-filter' ),
				/* translators: %s: text on the filter button on phones (e.g. Filters). */
				'"%s (3)" when three things are picked.' => __( '"%s (3)" when three things are picked.', 'woo-product-filter' ),
				'Show picked things as chips at the top' => __( 'Show picked things as chips at the top', 'woo-product-filter' ),
				'Each chip has an x to remove it.' => __( 'Each chip has an x to remove it.', 'woo-product-filter' ),
				'In the shop sidebar' => __( 'In the shop sidebar', 'woo-product-filter' ),
				'Next to the products. The classic spot shoppers expect.' => __( 'Next to the products. The classic spot shoppers expect.', 'woo-product-filter' ),
				'Above the products' => __( 'Above the products', 'woo-product-filter' ),
				'One row of dropdown buttons above the grid, with "All filters" for everything at once.' => __( 'One row of dropdown buttons above the grid, with "All filters" for everything at once.', 'woo-product-filter' ),
				'Drawer only' => __( 'Drawer only', 'woo-product-filter' ),
				'A "Filters" button on every screen size opens the drawer.' => __( 'A "Filters" button on every screen size opens the drawer.', 'woo-product-filter' ),
				'Shortcode or block' => __( 'Shortcode or block', 'woo-product-filter' ),
				'You place it yourself. We give you the code on the last step.' => __( 'You place it yourself. We give you the code on the last step.', 'woo-product-filter' ),
				'Step 5 of 7 · One question' => __( 'Step 5 of 7 · One question', 'woo-product-filter' ),
				'Where should the filter go?' => __( 'Where should the filter go?', 'woo-product-filter' ),
				'We looked at your shop page and found the product grid, so the filter can update it. Pick a spot; the preview shows it.' => __( 'We looked at your shop page and found the product grid, so the filter can update it. Pick a spot; the preview shows it.', 'woo-product-filter' ),
				'Placement' => __( 'Placement', 'woo-product-filter' ),
				'Product list selector' => __( 'Product list selector', 'woo-product-filter' ),
				'Run the check again' => __( 'Run the check again', 'woo-product-filter' ),
				'Fresh' => __( 'Fresh', 'woo-product-filter' ),
				'Will rebuild on publish' => __( 'Will rebuild on publish', 'woo-product-filter' ),
				'Step 6 of 7 · Set for you' => __( 'Step 6 of 7 · Set for you', 'woo-product-filter' ),
				'Fast and found by Google, from day one.' => __( 'Fast and found by Google, from day one.', 'woo-product-filter' ),
				'Five things, all on.' => __( 'Five things, all on.', 'woo-product-filter' ),
				'Six things, all on.' => __( 'Six things, all on.', 'woo-product-filter' ),
				'Each one says what it does. You can change them later in Speed and SEO.' => __( 'Each one says what it does. You can change them later in Speed and SEO.', 'woo-product-filter' ),
				'Index fresh' => __( 'Index fresh', 'woo-product-filter' ),
				'A ready list of every product\'s sizes, prices and stock, so counts answer in under 50 ms.' => __( 'A ready list of every product\'s sizes, prices and stock, so counts answer in under 50 ms.', 'woo-product-filter' ),
				'Counts from cache' => __( 'Counts from cache', 'woo-product-filter' ),
				'Counts are reused until a product changes.' => __( 'Counts are reused until a product changes.', 'woo-product-filter' ),
				'Clean links' => __( 'Clean links', 'woo-product-filter' ),
				'Helper parameters stay out of the address bar.' => __( 'Helper parameters stay out of the address bar.', 'woo-product-filter' ),
				'Canonical and noindex' => __( 'Canonical and noindex', 'woo-product-filter' ),
				'Filtered pages point Google to the plain page and ask not to be listed.' => __( 'Filtered pages point Google to the plain page and ask not to be listed.', 'woo-product-filter' ),
				'Bot speed limit' => __( 'Bot speed limit', 'woo-product-filter' ),
				'A crawler may load 30 filtered pages a minute. More than that waits.' => __( 'A crawler may load 30 filtered pages a minute. More than that waits.', 'woo-product-filter' ),
				'Allow AI shoppers' => __( 'Allow AI shoppers', 'woo-product-filter' ),
				'ChatGPT, Claude, Perplexity and Google\'s AI get a clean door, not every link combination.' => __( 'ChatGPT, Claude, Perplexity and Google\'s AI get a clean door, not every link combination.', 'woo-product-filter' ),
				'Nothing here changes how your shop looks. It changes how fast it answers and what Google sees.' => __( 'Nothing here changes how your shop looks. It changes how fast it answers and what Google sees.', 'woo-product-filter' ),
				'Classic mode is on: the index belongs to the 4.0 engine, so it starts when Classic mode is off.' => __( 'Classic mode is on: the index belongs to the 4.0 engine, so it starts when Classic mode is off.', 'woo-product-filter' ),
				/* translators: Where the filter shows, used in "in the sidebar of %s". */
				'your shop page' => __( 'your shop page', 'woo-product-filter' ),
				/* translators: Where the filter shows, used in "in the sidebar of %s". */
				'your category pages' => __( 'your category pages', 'woo-product-filter' ),
				/* translators: Where the filter shows, used in "in the sidebar of %s". */
				'your tag pages' => __( 'your tag pages', 'woo-product-filter' ),
				/* translators: Where the filter shows, used in "in the sidebar of %s". */
				'your shop and category pages' => __( 'your shop and category pages', 'woo-product-filter' ),
				/* translators: %s: where, e.g. "your shop page". Used in "Your filter is live %s." */
				'in the sidebar of %s' => __( 'in the sidebar of %s', 'woo-product-filter' ),
				/* translators: %s: where, e.g. "your shop page". Used in "Your filter is live %s." */
				'above the products on %s' => __( 'above the products on %s', 'woo-product-filter' ),
				/* translators: 1: text on the filter button (e.g. Filters), 2: where, e.g. "your shop page". Used in "Your filter is live %s." */
				'behind a "%1$s" button on %2$s' => __( 'behind a "%1$s" button on %2$s', 'woo-product-filter' ),
				'Placed in the shop sidebar' => __( 'Placed in the shop sidebar', 'woo-product-filter' ),
				'Placed above the products' => __( 'Placed above the products', 'woo-product-filter' ),
				'Placed as a drawer on every screen' => __( 'Placed as a drawer on every screen', 'woo-product-filter' ),
				'Shortcode or block, shows only where you put it' => __( 'Shortcode or block, shows only where you put it', 'woo-product-filter' ),
				'Step 7 of 7 · Saved' => __( 'Step 7 of 7 · Saved', 'woo-product-filter' ),
				'Step 7 of 7 · Live' => __( 'Step 7 of 7 · Live', 'woo-product-filter' ),
				'Step 7 of 7 · Ready' => __( 'Step 7 of 7 · Ready', 'woo-product-filter' ),
				'Your filter is ready. Paste it where you want it.' => __( 'Your filter is ready. Paste it where you want it.', 'woo-product-filter' ),
				'Everything checks out. Publish when you are ready.' => __( 'Everything checks out. Publish when you are ready.', 'woo-product-filter' ),
				'It shows only where you paste this shortcode, or where you add the Product Filter block or Elementor widget.' => __( 'It shows only where you paste this shortcode, or where you add the Product Filter block or Elementor widget.', 'woo-product-filter' ),
				'Publishing saves the filter. It shows nowhere until you paste its shortcode or add its block. You get the shortcode here right after publishing.' => __( 'Publishing saves the filter. It shows nowhere until you paste its shortcode or add its block. You get the shortcode here right after publishing.', 'woo-product-filter' ),
				'Copy' => __( 'Copy', 'woo-product-filter' ),
				/* translators: %s: where the filter shows, e.g. "in the sidebar of your shop page". */
				'Your filter is live %s.' => __( 'Your filter is live %s.', 'woo-product-filter' ),
				'Open Filters to edit it. To show it on another page too, use its shortcode or block.' => __( 'Open Filters to edit it. To show it on another page too, use its shortcode or block.', 'woo-product-filter' ),
				/* translators: %s: where the filter shows, e.g. "in the sidebar of your shop page". */
				'Publishing puts the filter %s. You can undo it from Filters, History, at any time.' => __( 'Publishing puts the filter %s. You can undo it from Filters, History, at any time.', 'woo-product-filter' ),
				'Filter name' => __( 'Filter name', 'woo-product-filter' ),
				'Only you see this name, on the Filters screen. Shoppers never see it.' => __( 'Only you see this name, on the Filters screen. Shoppers never see it.', 'woo-product-filter' ),
				/* translators: %s: filter name. */
				'Name: %s' => __( 'Name: %s', 'woo-product-filter' ),
				/* translators: 1: number of products, 2: number of variations. */
				'Catalogue scanned: %1$s products, %2$s variations' => __( 'Catalogue scanned: %1$s products, %2$s variations', 'woo-product-filter' ),
				/* translators: 1: number of filters, 2: filter names, comma separated. */
				'%1$s filters chosen: %2$s' => __( '%1$s filters chosen: %2$s', 'woo-product-filter' ),
				/* translators: %s: "drawer on", "drawer off" or "blocks stack". */
				'Looks good on a phone: %s' => __( 'Looks good on a phone: %s', 'woo-product-filter' ),
				/* translators: Used in "Looks good on a phone: %s". */
				'drawer on' => __( 'drawer on', 'woo-product-filter' ),
				/* translators: Used in "Looks good on a phone: %s". */
				'drawer off' => __( 'drawer off', 'woo-product-filter' ),
				/* translators: Used in "Looks good on a phone: %s". */
				'blocks stack' => __( 'blocks stack', 'woo-product-filter' ),
				/* translators: 1: placement (e.g. Placed in the shop sidebar), 2: CSS selector of the product grid. */
				'%1$s: product grid found (%2$s)' => __( '%1$s: product grid found (%2$s)', 'woo-product-filter' ),
				/* translators: 1: placement (e.g. Placed in the shop sidebar), 2: CSS selector of the product grid. */
				'%1$s: product grid set to %2$s' => __( '%1$s: product grid set to %2$s', 'woo-product-filter' ),
				/* translators: 1: "classic engine", "index fresh" or "index rebuilding", 2: "cache on" or "cache off", 3: "clean links on" or "clean links off", 4: "bots calm" or "bots free". */
				'Speed and SEO: %1$s, %2$s, %3$s, %4$s' => __( 'Speed and SEO: %1$s, %2$s, %3$s, %4$s', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'classic engine' => __( 'classic engine', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'index fresh' => __( 'index fresh', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'index rebuilding' => __( 'index rebuilding', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'cache on' => __( 'cache on', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'cache off' => __( 'cache off', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'clean links on' => __( 'clean links on', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'clean links off' => __( 'clean links off', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'bots calm' => __( 'bots calm', 'woo-product-filter' ),
				/* translators: Used in "Speed and SEO: %1$s, %2$s, %3$s, %4$s". */
				'bots free' => __( 'bots free', 'woo-product-filter' ),
				'Published' => __( 'Published', 'woo-product-filter' ),
				/* translators: %s: name of the paused filter. */
				'One page, one filter: we paused the older filter (%s) on the same pages. It still works where the shortcode is pasted. Undo from Filters, History.' => __( 'One page, one filter: we paused the older filter (%s) on the same pages. It still works where the shortcode is pasted. Undo from Filters, History.', 'woo-product-filter' ),
				/* translators: 1: number of paused filters, 2: their names, comma separated. */
				'One page, one filter: we paused %1$s older filters (%2$s) on the same pages. They still work where the shortcode is pasted. Undo from Filters, History.' => __( 'One page, one filter: we paused %1$s older filters (%2$s) on the same pages. They still work where the shortcode is pasted. Undo from Filters, History.', 'woo-product-filter' ),
				'Open Filters' => __( 'Open Filters', 'woo-product-filter' ),
				'Open the builder' => __( 'Open the builder', 'woo-product-filter' ),
				'See it on the shop' => __( 'See it on the shop', 'woo-product-filter' ),
				'Your first week card is scheduled' => __( 'Your first week card is scheduled', 'woo-product-filter' ),
				/* translators: %s: a date (e.g. 2 January). */
				'On %s we show what shoppers used and suggest the first small change, like "nobody used On sale, remove it?"' => __( 'On %s we show what shoppers used and suggest the first small change, like "nobody used On sale, remove it?"', 'woo-product-filter' ),
				'Put it on a page' => __( 'Put it on a page', 'woo-product-filter' ),
				'Put it somewhere else too' => __( 'Put it somewhere else too', 'woo-product-filter' ),
				'The filter shows only where you put it. Use one of these.' => __( 'The filter shows only where you put it. Use one of these.', 'woo-product-filter' ),
				'The shortcode is ready once you publish.' => __( 'The shortcode is ready once you publish.', 'woo-product-filter' ),
				/* translators: %s: where the filter shows, e.g. "in the sidebar of your shop page". */
				'The filter is placed %s. For any other page, use one of these.' => __( 'The filter is placed %s. For any other page, use one of these.', 'woo-product-filter' ),
				'Block: Product Filter' => __( 'Block: Product Filter', 'woo-product-filter' ),
				'Elementor: Product Filter widget' => __( 'Elementor: Product Filter widget', 'woo-product-filter' ),
				'Drag it in' => __( 'Drag it in', 'woo-product-filter' ),
				'Speed and SEO, set for you' => __( 'Speed and SEO, set for you', 'woo-product-filter' ),
				/* translators: %s: how long ago the index was built (e.g. 5 min ago). */
				'Index fresh, %s' => __( 'Index fresh, %s', 'woo-product-filter' ),
				'Index rebuilding' => __( 'Index rebuilding', 'woo-product-filter' ),
				'Change these in Speed and SEO' => __( 'Change these in Speed and SEO', 'woo-product-filter' ),
				'On' => __( 'On', 'woo-product-filter' ),
				'Off' => __( 'Off', 'woo-product-filter' ),
				/* translators: %s: number of minutes. */
				'%s min ago' => __( '%s min ago', 'woo-product-filter' ),
				/* translators: %s: number of hours. */
				'%s h ago' => __( '%s h ago', 'woo-product-filter' ),
				'Copied' => __( 'Copied', 'woo-product-filter' ),
				'Publishing…' => __( 'Publishing…', 'woo-product-filter' ),
			),
		);
		WooBeWoo_PF_Frame::_()->addJSVar( 'woobewoo-pf-admin-setup', 'wpfSetupData', $data );

		$this->assign( 'data', $data );
		return parent::getContent( 'setupWizard' );
	}

	/**
	 * Scan data that the wizard needs (scores stripped).
	 */
	public function publicScan( $scan ) {
		unset( $scan['store_type']['scores'] );
		$scan['attributes'] = array_values( $scan['attributes'] );
		return $scan;
	}

	/**
	 * "First week" card for the Filters list (ink card), or empty string.
	 */
	public function getFirstWeekCard() {
		$card = $this->getModel()->getFirstWeekCard();
		if ( ! $card ) {
			return '';
		}
		$this->assign( 'card', $card );
		$this->assign( 'editLink', WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->getEditLink( $card['filter_id'] ) );
		$this->assign( 'nonce', wp_create_nonce( 'woobewoo-pf-save-nonce' ) );
		return parent::getContent( 'setupFirstWeekCard' );
	}

	/**
	 * 4.1.2: the Pro line on the last step of the wizard, after Publish (Free only).
	 */
	private function proLine() {
		if ( WooBeWoo_PF_Frame::_()->isPro() || ! file_exists( WPF_MODULES_DIR . 'upgrade' . WPF_DS . 'class-woobewoo-pf-upgrade-screen.php' ) ) {
			return null;
		}
		require_once WPF_MODULES_DIR . 'upgrade' . WPF_DS . 'class-woobewoo-pf-upgrade-screen.php';
		$lines = WooBeWoo_PF_Upgrade_Screen::lines();
		return array(
			'title' => __( 'Want multi-color swatches, buttons or every slider style?', 'woo-product-filter' ),
			'text'  => __( 'Pro adds them to this filter, plus Insights on what shoppers looked for and could not find.', 'woo-product-filter' ) . ' ' . $lines['from'] . ' ' . $lines['refund'],
			'url'   => WooBeWoo_PF_Upgrade_Screen::pricingUrl( 'setup', 'published' ),
			'get'   => __( 'Get Pro', 'woo-product-filter' ),
			'pill'  => __( 'Pro', 'woo-product-filter' ),
		);
	}
}
