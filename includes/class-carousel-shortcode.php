<?php
/**
 * Registers the [upsell_carousel] shortcode and handles AJAX add-to-cart.
 *
 * SHORTCODE USAGE
 * ───────────────
 * [upsell_carousel]
 * [upsell_carousel count="8" columns="4" title="What You Might Also Like" orderby="rand"]
 *
 * Attributes
 * ──────────
 *   count   (int)    Total products to fetch and render.     Default: 8
 *   columns (int)    Fully-visible slides at desktop (1–6).  Default: 4
 *                    The next card will always peek at ~30 % width.
 *   title   (string) Heading above the carousel.             Default: "What You Might Also Like"
 *   orderby (string) rand | date | title | popularity | rating | price.  Default: rand
 */

defined( 'ABSPATH' ) || exit;

class RI_Carousel_Shortcode {

	public function __construct() {
		add_shortcode( 'upsell_carousel', [ $this, 'render' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ] );

		// AJAX add-to-cart (logged-in and guest)
		add_action( 'wp_ajax_ri_add_to_cart',        [ $this, 'ajax_add_to_cart' ] );
		add_action( 'wp_ajax_nopriv_ri_add_to_cart', [ $this, 'ajax_add_to_cart' ] );
	}

	// -----------------------------------------------------------------------
	// Assets
	// -----------------------------------------------------------------------

	public function register_assets(): void {
		wp_register_style(
			'ri-carousel',
			RI_URL . 'assets/css/carousel.css',
			[],
			RI_VERSION
		);

		// WoodMart ships Swiper and registers it as 'swiper'.
		// If for some reason it isn't registered yet we fall back to our own copy.
		$swiper_handle = wp_script_is( 'swiper', 'registered' ) ? 'swiper' : 'ri-swiper';

		if ( 'ri-swiper' === $swiper_handle ) {
			wp_register_script(
				'ri-swiper',
				'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js',
				[],
				'11',
				true
			);
			wp_register_style(
				'ri-swiper-css',
				'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css',
				[],
				'11'
			);
		}

		wp_register_script(
			'ri-carousel',
			RI_URL . 'assets/js/carousel.js',
			[ 'jquery', $swiper_handle ],
			RI_VERSION,
			true
		);
	}

	// -----------------------------------------------------------------------
	// Shortcode
	// -----------------------------------------------------------------------

	public function render( array $atts ): string {
		$atts = shortcode_atts( [
			'count'   => 8,
			'columns' => 4,
			'title'   => __( 'What You Might Also Like', 'related-items' ),
			'orderby' => 'rand',
		], $atts, 'upsell_carousel' );

		$count   = max( 1, (int) $atts['count'] );
		$columns = max( 1, min( 6, (int) $atts['columns'] ) );
		$title   = sanitize_text_field( $atts['title'] );
		$orderby = sanitize_key( $atts['orderby'] );

		$products = $this->query_products( $count, $orderby );

		if ( empty( $products ) ) {
			return '';
		}

		// Enqueue now that we know we need them.
		wp_enqueue_style( 'ri-carousel' );
		if ( wp_style_is( 'ri-swiper-css', 'registered' ) ) {
			wp_enqueue_style( 'ri-swiper-css' );
		}
		wp_enqueue_script( 'ri-carousel' );
		wp_localize_script( 'ri-carousel', 'riCarousel', [
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'ri_add_to_cart' ),
			'addingText'   => __( 'Adding…', 'related-items' ),
			'addedText'    => __( 'Added!', 'related-items' ),
			'cartUrl'      => wc_get_cart_url(),
		] );

		ob_start();
		$this->output_carousel( $products, $columns, $title );
		return ob_get_clean();
	}

	// -----------------------------------------------------------------------
	// Product query
	// -----------------------------------------------------------------------

	private function query_products( int $count, string $orderby ): array {
		$visible_cats = RI_Product_Visibility::get_visible_category_ids();

		if ( empty( $visible_cats ) ) {
			return [];
		}

		$allowed_orderby = [ 'rand', 'date', 'title', 'popularity', 'rating', 'price' ];
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'rand';
		}

		$args = [
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $count,
			'orderby'        => $orderby,
			'tax_query'      => [ [
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => $visible_cats,
				'operator' => 'IN',
			] ],
		];

		// Respect the WooCommerce "hide out-of-stock" setting.
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
			$args['meta_query'] = [ [
				'key'     => '_stock_status',
				'value'   => 'instock',
				'compare' => '=',
			] ];
		}

		$query = new WP_Query( $args );
		return $query->posts ?: [];
	}

	// -----------------------------------------------------------------------
	// HTML output
	// -----------------------------------------------------------------------

	private function output_carousel( array $products, int $columns, string $title ): void {
		$id = 'ri-carousel-' . wp_unique_id();
		// Pass columns to JS; peek is handled by adding 0.3 in the JS.
		?>
		<div class="ri-carousel-wrap">

			<?php if ( $title ) : ?>
				<h2 class="ri-carousel-title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>

			<div class="swiper ri-carousel"
			     id="<?php echo esc_attr( $id ); ?>"
			     data-columns="<?php echo esc_attr( $columns ); ?>">

				<div class="swiper-wrapper">
					<?php foreach ( $products as $post ) : ?>
						<?php $this->output_product_card( $post ); ?>
					<?php endforeach; ?>
				</div>

				<div class="swiper-button-prev ri-nav-prev"></div>
				<div class="swiper-button-next ri-nav-next"></div>
			</div>

		</div>
		<?php
	}

	private function output_product_card( WP_Post $post ): void {
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return;
		}

		$id          = $product->get_id();
		$url         = get_permalink( $id );
		$name        = $product->get_name();
		$price_html  = $product->get_price_html();
		$image_id    = $product->get_image_id();
		$img_url     = $image_id
			? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' )
			: wc_placeholder_img_src( 'woocommerce_thumbnail' );
		$img_alt     = $image_id
			? (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true )
			: $name;

		$purchasable = $product->is_purchasable() && $product->is_in_stock();
		$is_variable = $product->is_type( 'variable' );
		$min_qty     = max( 1, (int) $product->get_min_purchase_quantity() );
		$max_qty     = (int) $product->get_max_purchase_quantity(); // -1 = unlimited
		?>
		<div class="swiper-slide ri-product-card">
			<div class="ri-card-inner">

				<a href="<?php echo esc_url( $url ); ?>" class="ri-card-image-link">
					<img
						src="<?php echo esc_url( $img_url ); ?>"
						alt="<?php echo esc_attr( $img_alt ); ?>"
						class="ri-card-image"
						loading="lazy"
					/>
				</a>

				<div class="ri-card-body">

					<a href="<?php echo esc_url( $url ); ?>" class="ri-card-name">
						<?php echo esc_html( $name ); ?>
					</a>

					<div class="ri-card-price">
						<?php echo wp_kses_post( $price_html ); ?>
					</div>

					<?php if ( $purchasable ) : ?>

						<div class="ri-card-atc">
							<div class="ri-qty-wrap">
								<button
									type="button"
									class="ri-qty-btn ri-qty-minus"
									aria-label="<?php esc_attr_e( 'Decrease quantity', 'related-items' ); ?>"
								>&#8722;</button>

								<input
									type="number"
									class="ri-qty-input"
									value="<?php echo esc_attr( $min_qty ); ?>"
									min="<?php echo esc_attr( $min_qty ); ?>"
									<?php echo ( $max_qty > 0 ) ? 'max="' . esc_attr( $max_qty ) . '"' : ''; ?>
									step="1"
									aria-label="<?php esc_attr_e( 'Quantity', 'related-items' ); ?>"
								/>

								<button
									type="button"
									class="ri-qty-btn ri-qty-plus"
									aria-label="<?php esc_attr_e( 'Increase quantity', 'related-items' ); ?>"
								>&#43;</button>
							</div>

							<?php if ( $is_variable ) : ?>
								<a href="<?php echo esc_url( $url ); ?>" class="ri-atc-btn button">
									<?php esc_html_e( 'Select Options', 'related-items' ); ?>
								</a>
							<?php else : ?>
								<button
									type="button"
									class="ri-atc-btn button"
									data-product-id="<?php echo esc_attr( $id ); ?>"
								><?php esc_html_e( 'Add to Cart', 'related-items' ); ?></button>
							<?php endif; ?>
						</div>

					<?php else : ?>

						<div class="ri-out-of-stock">
							<a href="<?php echo esc_url( $url ); ?>" class="button ri-view-btn">
								<?php esc_html_e( 'View Product', 'related-items' ); ?>
							</a>
						</div>

					<?php endif; ?>

				</div><!-- .ri-card-body -->
			</div><!-- .ri-card-inner -->
		</div><!-- .swiper-slide -->
		<?php
	}

	// -----------------------------------------------------------------------
	// AJAX add-to-cart
	// -----------------------------------------------------------------------

	public function ajax_add_to_cart(): void {
		check_ajax_referer( 'ri_add_to_cart', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$quantity   = isset( $_POST['quantity'] )
			? wc_stock_amount( wp_unslash( $_POST['quantity'] ) )
			: 1;

		if ( ! $product_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid product.', 'related-items' ) ] );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			wp_send_json_error( [ 'message' => __( 'Product is not available.', 'related-items' ) ] );
		}

		$cart_item_key = WC()->cart->add_to_cart( $product_id, max( 1, $quantity ) );

		if ( ! $cart_item_key ) {
			// WooCommerce may have posted a notice explaining why it failed.
			$notices = wc_get_notices( 'error' );
			$message = ! empty( $notices )
				? wp_strip_all_tags( $notices[0]['notice'] )
				: __( 'Could not add to cart.', 'related-items' );
			wp_send_json_error( [ 'message' => $message ] );
		}

		// Return refreshed cart fragments so mini-cart updates without a page reload.
		WC_AJAX::get_refreshed_fragments();
	}
}
