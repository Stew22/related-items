/**
 * Related Items Carousel
 * Initialises Swiper carousels, handles qty +/- buttons, and AJAX add-to-cart.
 *
 * Depends on: jQuery, Swiper (already loaded by WoodMart or our own fallback)
 * wp_localize_script key: riCarousel
 */
(function ($) {
	'use strict';

	/* ------------------------------------------------------------------
	   Carousel initialisation
	   ------------------------------------------------------------------ */

	function initCarousels() {
		document.querySelectorAll('.ri-carousel:not(.ri-initialised)').forEach(function (el) {
			el.classList.add('ri-initialised');

			var columns    = parseFloat(el.dataset.columns) || 4;
			var peekSlides = columns + 0.3; // the 0.3 is the "peeking" half-card

			new Swiper(el, {
				slidesPerView : peekSlides,
				spaceBetween  : 20,
				navigation    : {
					nextEl : el.querySelector('.ri-nav-next'),
					prevEl : el.querySelector('.ri-nav-prev'),
				},
				// Equal-height slides via CSS flex — let Swiper know slides are auto height
				autoHeight : false,
				// Responsive breakpoints
				breakpoints: {
					0: {
						slidesPerView : 1.3,
						spaceBetween  : 12,
					},
					480: {
						slidesPerView : 2.3,
						spaceBetween  : 14,
					},
					768: {
						slidesPerView : Math.min( columns, 3 ) + 0.3,
						spaceBetween  : 16,
					},
					1024: {
						slidesPerView : peekSlides,
						spaceBetween  : 20,
					},
				},
			});
		});
	}

	/* ------------------------------------------------------------------
	   Quantity buttons
	   ------------------------------------------------------------------ */

	$(document).on('click', '.ri-qty-minus', function () {
		var $input = $(this).siblings('.ri-qty-input');
		var val    = parseInt($input.val(), 10) || 1;
		var min    = parseInt($input.attr('min'), 10) || 1;
		if (val > min) {
			$input.val(val - 1);
		}
	});

	$(document).on('click', '.ri-qty-plus', function () {
		var $input = $(this).siblings('.ri-qty-input');
		var val    = parseInt($input.val(), 10) || 1;
		var maxAttr = $input.attr('max');
		var max    = maxAttr ? parseInt(maxAttr, 10) : Infinity;
		if (val < max) {
			$input.val(val + 1);
		}
	});

	// Clamp manually-typed values when the field loses focus
	$(document).on('change', '.ri-qty-input', function () {
		var $input  = $(this);
		var val     = parseInt($input.val(), 10);
		var min     = parseInt($input.attr('min'), 10) || 1;
		var maxAttr = $input.attr('max');
		var max     = maxAttr ? parseInt(maxAttr, 10) : Infinity;

		if (isNaN(val) || val < min) {
			$input.val(min);
		} else if (val > max) {
			$input.val(max);
		}
	});

	/* ------------------------------------------------------------------
	   AJAX Add to Cart
	   ------------------------------------------------------------------ */

	$(document).on('click', '.ri-atc-btn[data-product-id]', function (e) {
		e.preventDefault();

		var $btn        = $(this);
		var productId   = $btn.data('product-id');
		var $card       = $btn.closest('.ri-product-card');
		var qty         = parseInt($card.find('.ri-qty-input').val(), 10) || 1;
		var origText    = $btn.text();

		$btn.text(riCarousel.addingText).prop('disabled', true).removeClass('ri-added');

		$.ajax({
			url  : riCarousel.ajaxUrl,
			type : 'POST',
			data : {
				action     : 'ri_add_to_cart',
				nonce      : riCarousel.nonce,
				product_id : productId,
				quantity   : qty,
			},
			success: function (response) {
				if (response && response.fragments) {
					// Update all cart fragments (mini-cart, header count, etc.)
					$.each(response.fragments, function (key, value) {
						$(key).replaceWith(value);
					});
					$(document.body).trigger('wc_fragments_refreshed');
				}

				$btn.text(riCarousel.addedText).addClass('ri-added');

				// Reset button after 2 seconds
				setTimeout(function () {
					$btn.text(origText).prop('disabled', false).removeClass('ri-added');
				}, 2000);
			},
			error: function () {
				// On network error just restore the button silently
				$btn.text(origText).prop('disabled', false);
			},
		});
	});

	/* ------------------------------------------------------------------
	   Boot
	   ------------------------------------------------------------------ */

	$(function () {
		initCarousels();
	});

	// Re-init if other code dynamically inserts a carousel (e.g. after a tab switch)
	$(document).on('ri_carousel_reinit', function () {
		initCarousels();
	});

}(jQuery));
