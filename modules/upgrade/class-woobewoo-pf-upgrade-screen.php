<?php
/**
 * Product Filter by WBW - Upgrade screen and the Pro offer (Free only, 4.0)
 *
 * One place for the Pro offer: plans (1, 5 or unlimited sites, yearly or lifetime), whole dollar prices,
 * the refund period and the links to woobewoo.com. The Upgrade tab, the builder's Pro moments, the
 * filters list card and the plugin row link all read it, so the offer reads the same everywhere.
 *
 * @version 4.1.2
 * @since   4.0.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Upgrade_Screen {

	/**
	 * The Pro offer. Prices are whole dollars ("$59", never "$59.99"); they match woobewoo.com.
	 * Buy buttons open the plugin page ('plugin'); the variation ids (yearly 2620/2621/2622, lifetime 9950/9406/9296) stay for add-ons that filter the offer.
	 *
	 * @since 4.1.2
	 */
	public static function offer() {
		$offer = array(
			'currency'    => '$',
			'refund_days' => 14,
			'plugin'      => 'https://woobewoo.com/woocommerce-product-filter/',
			'pricing'     => 'https://woobewoo.com/woocommerce-product-filter/pricing/',
			'checkout'    => 'https://woobewoo.com/checkout/',
			'plans'       => array(
				'1'         => array(
					'sites'       => __( '1 site', 'woo-product-filter' ),
					'year'        => 59,
					'lifetime'    => 99,
					'year_id'     => 2620,
					'lifetime_id' => 9950,
				),
				'5'         => array(
					'sites'       => __( '5 sites', 'woo-product-filter' ),
					'year'        => 89,
					'lifetime'    => 159,
					'year_id'     => 2621,
					'lifetime_id' => 9406,
				),
				'unlimited' => array(
					'sites'       => __( 'Unlimited sites', 'woo-product-filter' ),
					'year'        => 149,
					'lifetime'    => 249,
					'year_id'     => 2622,
					'lifetime_id' => 9296,
				),
			),
		);
		return apply_filters( 'woobewoo_pf_upgrade_offer', $offer );
	}

	/**
	 * Whole dollar price: 59 -> "$59".
	 *
	 * @since 4.1.2
	 */
	public static function money( $amount ) {
		$offer = self::offer();
		return $offer['currency'] . number_format_i18n( (float) $amount, 0 );
	}

	/**
	 * A woobewoo.com link with UTM tags, so sales from inside the plugin show up in analytics.
	 *
	 * @param string $url     Base URL.
	 * @param string $medium  Where in the plugin (upgrade-tab, builder, filters-list, plugin-row, setup, help).
	 * @param string $content Which button or feature.
	 * @param array  $args    Extra query args (add-to-cart).
	 *
	 * @since 4.1.2
	 */
	public static function link( $url, $medium, $content = '', $args = array() ) {
		$args = array_merge(
			$args,
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => sanitize_key( $medium ),
				'utm_campaign' => 'filter-free',
			)
		);
		if ( '' !== $content ) {
			$args['utm_content'] = sanitize_key( $content );
		}
		return add_query_arg( $args, $url );
	}

	/**
	 * The pricing page link.
	 *
	 * @since 4.1.2
	 */
	public static function pricingUrl( $medium, $content = '' ) {
		$offer = self::offer();
		return self::link( $offer['pricing'], $medium, $content );
	}

	/**
	 * A Buy button: the plugin page on woobewoo.com, tagged with the plan the user picked.
	 * (Was straight to checkout with the plan in the cart until 4.1.3.)
	 *
	 * @param string $plan '1', '5' or 'unlimited'.
	 * @param string $term 'year' or 'lifetime'.
	 *
	 * @since 4.1.2
	 */
	public static function buyUrl( $plan, $term, $medium = 'upgrade-tab' ) {
		$offer = self::offer();
		if ( empty( $offer['plugin'] ) ) {
			return self::pricingUrl( $medium, $plan . '-' . $term );
		}
		return self::link( $offer['plugin'], $medium, $plan . '-' . $term );
	}

	/**
	 * Short lines every Pro moment repeats.
	 *
	 * @since 4.1.2
	 */
	public static function lines() {
		$offer = self::offer();
		$one   = $offer['plans']['1'];
		return array(
			/* translators: 1: yearly price, 2: lifetime price */
			'from'   => sprintf( __( 'Pro from %1$s a year, or %2$s once for life.', 'woo-product-filter' ), self::money( $one['year'] ), self::money( $one['lifetime'] ) ),
			'sites'  => __( '1, 5 or unlimited sites. Updates and support included.', 'woo-product-filter' ),
			/* translators: %d: number of days */
			'refund' => sprintf( __( '%d-day money back on every purchase and renewal, no questions asked.', 'woo-product-filter' ), (int) $offer['refund_days'] ),
		);
	}

	/**
	 * Back compat (4.0): the 1 site prices and the main link. Filter `woobewoo_pf_upgrade_prices` still runs.
	 */
	public static function prices() {
		$offer = self::offer();
		$one   = $offer['plans']['1'];
		return apply_filters(
			'woobewoo_pf_upgrade_prices',
			array(
				'year'     => self::money( $one['year'] ),
				'lifetime' => self::money( $one['lifetime'] ),
				'url'      => self::pricingUrl( 'upgrade-tab', 'see-pro' ),
			)
		);
	}

	/**
	 * What Pro adds, in plain words (design spec section 5).
	 *
	 * 4.0.0: every line is checked against what Free already ships. Basic swatches (one colour or one
	 * picture per value, modules/swatches) and the AI shopping readiness score (modules/abilities,
	 * shown on Speed and SEO) are Free, so the cards no longer sell them; Pro adds up to four colours
	 * per value and the agent screen (per ability switches, MCP endpoint, plain words bar, clean up).
	 * 4.1.2: the storefront looks come first; that is what most shops buy Pro for.
	 */
	public static function cards() {
		return array(
			array(
				'title' => __( 'More blocks and looks', 'woo-product-filter' ),
				'text'  => __( 'Search by text with suggestions, search by number, vendors, multi-color swatches (up to four colors per value; Free has one color or one picture), buttons and switches with your own colors, every slider style, category pictures, an A to Z index, and filters on any page.', 'woo-product-filter' ),
			),
			array(
				'title' => __( 'Insights', 'woo-product-filter' ),
				'text'  => __( 'Demand you could not serve (zero result combinations), filters nobody uses, sold out sizes shoppers wanted, revenue per filter, a weekly email and a CSV export.', 'woo-product-filter' ),
			),
			array(
				'title' => __( 'Answer pages', 'woo-product-filter' ),
				'text'  => __( 'An approval queue fed by real demand. Each row: the combination, how many shoppers asked, a suggested title, H1, meta and intro. Approve, edit or skip. Sitemap and FAQ schema on.', 'woo-product-filter' ),
			),
			array(
				'title' => __( 'Merchandising', 'woo-product-filter' ),
				'text'  => __( 'Pin, boost and bury rules inside filtered results with presets like "boost in stock" and "bury low margin", on a schedule.', 'woo-product-filter' ),
			),
			array(
				'title' => __( 'AI and agents', 'woo-product-filter' ),
				'text'  => __( 'An AI and agents screen: an on/off switch per agent ability and the MCP endpoint shown. A plain words bar above the filter. An attribute clean up assistant that finds "XL" and "X-Large". The readiness score you already have in Free gets its fixes next to it, and an optional AI model refines the smart setup suggestions.', 'woo-product-filter' ),
			),
			array(
				'title' => __( 'Support within one business day', 'woo-product-filter' ),
				'text'  => __( 'First reply within one business day. That promise is public. Free stays on the wordpress.org forum.', 'woo-product-filter' ),
			),
		);
	}

	/**
	 * The plans: three cards, yearly and lifetime price, a buy button for each.
	 *
	 * @param string $medium UTM medium for the buttons.
	 *
	 * @since 4.1.2
	 */
	public static function plansHtml( $medium = 'upgrade-tab' ) {
		$offer = self::offer();
		$lines = self::lines();
		ob_start();
		?>
		<div class="wbw-plans">
			<?php foreach ( $offer['plans'] as $key => $plan ) { ?>
				<section class="wbw-plan" aria-label="<?php echo esc_attr( $plan['sites'] ); ?>">
					<span class="wbw-plan__sites"><?php echo esc_html( $plan['sites'] ); ?></span>
					<p class="wbw-plan__price"><strong><?php echo esc_html( self::money( $plan['lifetime'] ) ); ?></strong> <span><?php esc_html_e( 'once, for life', 'woo-product-filter' ); ?></span></p>
					<p class="wbw-plan__price wbw-plan__price--year"><strong><?php echo esc_html( self::money( $plan['year'] ) ); ?></strong> <span><?php esc_html_e( 'a year', 'woo-product-filter' ); ?></span></p>
					<div class="wbw-plan__actions">
						<a class="wbw-btn wbw-btn--primary" href="<?php echo esc_url( self::buyUrl( (string) $key, 'lifetime', $medium ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy lifetime', 'woo-product-filter' ); ?></a>
						<a class="wbw-btn" href="<?php echo esc_url( self::buyUrl( (string) $key, 'year', $medium ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy yearly', 'woo-product-filter' ); ?></a>
					</div>
				</section>
			<?php } ?>
		</div>
		<p class="wbw-small wbw-plans__note"><?php echo esc_html( $lines['sites'] . ' ' . $lines['refund'] ); ?> <a href="<?php echo esc_url( self::pricingUrl( $medium, 'compare' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Compare plans on woobewoo.com', 'woo-product-filter' ); ?></a></p>
		<?php
		return ob_get_clean();
	}

	/**
	 * Shared CSS for the plans and the Pro moments (printed once per screen).
	 *
	 * @since 4.1.2
	 */
	public static function css() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return '<style id="wpf-pro-offer">'
			. '.wbw-plans{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin:16px 0 8px}'
			. '@media (max-width:900px){.wbw-plans{grid-template-columns:1fr}}'
			. '.wbw-plan{background:#fff;border:2px solid #F5B82E;border-radius:12px;padding:20px;display:flex;flex-direction:column;gap:6px}'
			. '.wbw-plan__sites{font-weight:700;font-size:15px}'
			. '.wbw-plan__price{margin:0;font-size:14px;color:#3c3a33}.wbw-plan__price strong{font-size:28px;line-height:1.1;color:#171509}'
			. '.wbw-plan__price--year strong{font-size:18px}'
			. '.wbw-plan__actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}'
			. '.wbw-plans__note{margin:4px 0 0}'
			. '.wbw-pro-pill{display:inline-block;margin-left:6px;padding:1px 7px;border-radius:999px;background:#F5B82E;color:#171509;font-size:11px;font-weight:700;line-height:1.6;vertical-align:middle}'
			. '.wbw-pro-strip{display:flex;align-items:center;gap:16px;flex-wrap:wrap;background:#FFF6DD;border:2px solid #F5B82E;border-radius:12px;padding:16px 20px;margin:16px 0}'
			. '.wbw-pro-strip__text{flex:1 1 320px;min-width:0}.wbw-pro-strip__text strong{display:block;font-size:15px;margin-bottom:2px}'
			. '.wbw-pro-strip__text p{margin:0}'
			. '.wbw .wbw-plan .wbw-btn--primary,.wbw .wbw-pro-strip .wbw-btn--primary,.wbw-plan .wbw-btn--primary,.wbw-pro-strip .wbw-btn--primary{background:#F5B82E;color:#171509}'
			. '.wbw .wbw-plan .wbw-btn--primary:hover,.wbw .wbw-pro-strip .wbw-btn--primary:hover{background:#FFC94D}'
			. '</style>';
	}

	/**
	 * A Pro strip for Free screens (filters list, setup wizard, help): one line of value, the price line, one button.
	 *
	 * @param string $medium  UTM medium.
	 * @param string $title   Bold first line.
	 * @param string $text    Second line.
	 *
	 * @since 4.1.2
	 */
	public static function strip( $medium, $title, $text, $offer = true ) {
		if ( WooBeWoo_PF_Frame::_()->isPro() ) {
			return '';
		}
		$lines = self::lines();
		$tab   = WooBeWoo_PF_Frame::_()->getModule( 'options' ) ? WooBeWoo_PF_Frame::_()->getModule( 'options' )->getTabUrl( 'gopro' ) : '';
		ob_start();
		echo self::css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS
		?>
		<section class="wbw-pro-strip" aria-label="<?php esc_attr_e( 'Pro', 'woo-product-filter' ); ?>">
			<div class="wbw-pro-strip__text">
				<strong><?php echo esc_html( $title ); ?><span class="wbw-pro-pill"><?php esc_html_e( 'Pro', 'woo-product-filter' ); ?></span></strong>
				<p class="wbw-small"><?php echo esc_html( $offer ? $text . ' ' . $lines['from'] . ' ' . $lines['refund'] : $text ); ?></p>
			</div>
			<div class="wbw-actions">
				<a class="wbw-btn wbw-btn--primary" href="<?php echo esc_url( self::pricingUrl( $medium, 'get-pro' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'woo-product-filter' ); ?></a>
				<?php if ( $tab ) { ?>
					<a class="wbw-btn" href="<?php echo esc_url( $tab ); ?>"><?php esc_html_e( 'What Pro adds', 'woo-product-filter' ); ?></a>
				<?php } ?>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render the screen: plans first, then what Pro adds.
	 */
	public static function render() {
		$lines = self::lines();
		ob_start();
		echo self::css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS
		?>
		<div>
			<h1 class="wbw-h1 wbw-h1--page"><?php esc_html_e( 'Get Pro', 'woo-product-filter' ); ?></h1>
			<p class="wbw-small" style="margin-top:6px"><?php echo esc_html( $lines['from'] . ' ' . __( 'Everything in Free keeps working; Pro adds to it.', 'woo-product-filter' ) ); ?></p>
		</div>
		<?php echo self::plansHtml( 'upgrade-tab' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?>
		<h2 class="wbw-h2" style="margin-top:12px"><?php esc_html_e( 'What Pro adds', 'woo-product-filter' ); ?></h2>
		<div class="wbw-grid2">
			<?php foreach ( self::cards() as $card ) { ?>
				<section class="wbw-card" aria-label="<?php echo esc_attr( $card['title'] ); ?>">
					<h2 class="wbw-h2"><?php echo esc_html( $card['title'] ); ?></h2>
					<p class="wbw-small"><?php echo esc_html( $card['text'] ); ?></p>
				</section>
			<?php } ?>
		</div>
		<section class="wbw-card wbw-card--ink" aria-label="<?php esc_attr_e( 'Prices', 'woo-product-filter' ); ?>" style="flex-direction:row;align-items:center;flex-wrap:wrap;gap:24px;padding:24px 28px">
			<div style="flex:1 1 320px;min-width:0">
				<span class="wbw-kicker" style="margin-bottom:6px"><?php esc_html_e( 'Pro', 'woo-product-filter' ); ?></span>
				<h2 style="font-size:22px;line-height:1.15;margin-bottom:8px"><?php echo esc_html( $lines['from'] ); ?></h2>
				<p class="wbw-small"><?php echo esc_html( $lines['sites'] . ' ' . $lines['refund'] ); ?></p>
			</div>
			<div class="wbw-actions">
				<a class="wbw-btn wbw-btn--primary" href="<?php echo esc_url( self::buyUrl( '1', 'lifetime', 'upgrade-tab' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'woo-product-filter' ); ?></a>
				<a class="wbw-btn" href="<?php echo esc_url( self::pricingUrl( 'upgrade-tab', 'bottom-compare' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Compare plans', 'woo-product-filter' ); ?></a>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}
}
