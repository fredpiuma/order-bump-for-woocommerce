<?php

/**
 * Renderização e JS do checkout (order bump e embalagem).
 *
 * Trait usado por CTOB_Order_Bump (order-bump-for-woocommerce.php).
 */

// Impede acesso direto ao arquivo.
if (! defined('ABSPATH')) {
    exit;
}

trait CTOB_Frontend_Trait
{

	/* =========================================================================
	 * FRONTEND / CHECKOUT
	 * ========================================================================= */

    /**
     * Enfileira o JS do checkout (inline, anexado ao jquery) apenas na página
     * de checkout — nunca na página de "pedido recebido".
     */
    public function enqueue_checkout_assets()
    {
        if (! function_exists('is_checkout') || ! is_checkout() || is_order_received_page()) {
            return;
        }

        wp_enqueue_script('jquery');

        $js = $this->get_checkout_inline_js();

        wp_add_inline_script('jquery', $js);
    }

    /**
     * Monta o JS inline do checkout usando delegação de eventos, já que os
     * containers .ctob-bump e .ctob-pack são re-renderizados pelo servidor a
     * cada "update_checkout" (WooCommerce/Fluid Checkout recarregam a review order).
     *
     * @return string
     */
    private function get_checkout_inline_js()
    {
        $template = <<<'JS'
(function ($) {
	'use strict';

	function ctobFormatBRL(value) {
		value = (parseFloat(value) || 0).toFixed(2);
		var parts = value.split('.');
		var intPart = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
		return 'R$ ' + intPart + ',' + parts[1];
	}

	function ctobClampQty($input) {
		var min = parseInt($input.attr('min'), 10) || 1;
		var max = parseInt($input.attr('max'), 10) || 99;
		var val = parseInt($input.val(), 10);

		if (isNaN(val) || val < min) {
			val = min;
		}
		if (val > max) {
			val = max;
		}

		$input.val(val);
		return val;
	}

	function ctobUpdateSubtotal($item) {
		var price = parseFloat($item.attr('data-price')) || 0;
		var qty = parseInt($item.find('.ctob-bump-qty-input').val(), 10) || 1;
		$item.find('.ctob-bump-subtotal-value').text(ctobFormatBRL(price * qty));
	}

	// Delegação de eventos: o HTML do bump é re-renderizado pelo servidor
	// a cada "update_checkout", então handlers diretos seriam perdidos.
	$(document).on('click', '.ctob-bump-qty-minus', function (e) {
		e.preventDefault();
		var $group = $(this).closest('.ctob-bump-qty-group');
		var $input = $group.find('.ctob-bump-qty-input');
		var min = parseInt($input.attr('min'), 10) || 1;
		var val = (parseInt($input.val(), 10) || min) - 1;

		if (val < min) {
			val = min;
		}

		$input.val(val);
		ctobUpdateSubtotal($input.closest('.ctob-bump-item'));
	});

	$(document).on('click', '.ctob-bump-qty-plus', function (e) {
		e.preventDefault();
		var $group = $(this).closest('.ctob-bump-qty-group');
		var $input = $group.find('.ctob-bump-qty-input');
		var max = parseInt($input.attr('max'), 10) || 99;
		var val = (parseInt($input.val(), 10) || 0) + 1;

		if (val > max) {
			val = max;
		}

		$input.val(val);
		ctobUpdateSubtotal($input.closest('.ctob-bump-item'));
	});

	$(document).on('input change', '.ctob-bump-qty-input', function () {
		var $input = $(this);
		ctobClampQty($input);
		ctobUpdateSubtotal($input.closest('.ctob-bump-item'));
	});

	$(document).on('click', '.ctob-bump-add-btn', function (e) {
		e.preventDefault();

		var $btn = $(this);

		if ($btn.prop('disabled')) {
			return;
		}

		var $item = $btn.closest('.ctob-bump-item');
		var $box = $btn.closest('.ctob-bump');
		var $input = $item.find('.ctob-bump-qty-input');
		var $msg = $item.find('.ctob-bump-message');
		var quantity = ctobClampQty($input);
		var productId = $item.attr('data-product-id');
		var nonce = $box.attr('data-nonce');
		var originalLabel = $btn.text();

		$msg.hide().text('');
		$btn.prop('disabled', true).text('__TXT_ADDING__');

		$.ajax({
			url: '__AJAX_URL__',
			type: 'POST',
			dataType: 'json',
			data: {
				action: '__AJAX_ACTION__',
				nonce: nonce,
				product_id: productId,
				quantity: quantity
			}
		}).done(function (response) {
			if (response && response.success) {
				$btn.text('__TXT_ADDED__');
				$(document.body).trigger('update_checkout');

				setTimeout(function () {
					$btn.prop('disabled', false).text(originalLabel);
				}, 2000);
			} else {
				var message = (response && response.data && response.data.message) ? response.data.message : '__TXT_ERROR__';
				$msg.text(message).show();
				$btn.prop('disabled', false).text(originalLabel);
			}
		}).fail(function () {
			$msg.text('__TXT_ERROR__').show();
			$btn.prop('disabled', false).text(originalLabel);
		});
	});

	// Embalagem: escolher um radio já aplica a escolha no carrinho.
	$(document).on('change', '.ctob-pack-radio', function () {
		var $box = $(this).closest('.ctob-pack');
		var $radios = $box.find('.ctob-pack-radio');
		var $msg = $box.find('.ctob-bump-message');
		var previous = $box.attr('data-current');
		var chosen = $(this).val();

		$msg.hide().text('');
		$radios.prop('disabled', true);

		function revert(message) {
			$radios.filter('[value="' + previous + '"]').prop('checked', true);
			$msg.text(message).show();
			$radios.prop('disabled', false);
		}

		$.ajax({
			url: '__AJAX_URL__',
			type: 'POST',
			dataType: 'json',
			data: {
				action: '__AJAX_PACK_ACTION__',
				nonce: $box.attr('data-nonce'),
				product_id: chosen
			}
		}).done(function (response) {
			if (response && response.success) {
				$box.attr('data-current', chosen);
				$radios.prop('disabled', false);
				$(document.body).trigger('update_checkout');
			} else {
				revert((response && response.data && response.data.message) ? response.data.message : '__TXT_ERROR__');
			}
		}).fail(function () {
			revert('__TXT_ERROR__');
		});
	});

})(jQuery);
JS;

        $replacements = array(
            '__AJAX_URL__'         => esc_url_raw(admin_url('admin-ajax.php')),
            '__AJAX_ACTION__'      => self::AJAX_ACTION,
            '__AJAX_PACK_ACTION__' => self::AJAX_PACK_ACTION,
            '__TXT_ADDING__'       => esc_js(__('Adicionando…', 'compre-tambem')),
            '__TXT_ADDED__'        => esc_js(__('✓ Adicionado', 'compre-tambem')),
            '__TXT_ERROR__'        => esc_js(__('Ocorreu um erro. Tente novamente.', 'compre-tambem')),
        );

        return strtr($template, $replacements);
    }

    /**
     * Monta os dados de exibição de um produto do order bump.
     *
     * @param WC_Product $product Produto elegível.
     * @return array
     */
    private function prepare_item_data(WC_Product $product)
    {
        $product_id    = $product->get_id();
        $cart_item_key = $this->find_cart_item_key($product_id);
        $in_cart       = (bool) $cart_item_key;
        $current_qty   = 1;

        if ($in_cart) {
            $cart_item   = WC()->cart->get_cart_item($cart_item_key);
            $current_qty = isset($cart_item['quantity']) ? absint($cart_item['quantity']) : 1;
        }

        $max_qty = 99;

        if ($product->managing_stock()) {
            $stock = $product->get_stock_quantity();

            if (null !== $stock) {
                $max_qty = max(1, absint($stock));
            }
        }

        if ($current_qty > $max_qty) {
            $current_qty = $max_qty;
        }

        $price     = (float) wc_get_price_to_display($product);
        $image_id  = $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : wc_placeholder_img_src('thumbnail');

        return array(
            'product'      => $product,
            'product_id'   => $product_id,
            'price'        => $price,
            'price_attr'   => number_format($price, wc_get_price_decimals(), '.', ''),
            'current_qty'  => $current_qty,
            'max_qty'      => $max_qty,
            'button_label' => $in_cart
                ? __('Atualizar quantidade', 'compre-tambem')
                : __('Adicionar ao pedido', 'compre-tambem'),
            'image_url'    => $image_url,
        );
    }

    /**
     * Imprime o CSS e as boxes (order bump e, depois, embalagem) no checkout,
     * acima ou abaixo do botão de finalizar compra (ver get_position()).
     */
    public function render_bump()
    {
        if (! function_exists('WC') || ! WC()->cart) {
            return;
        }

        $items = array();

        if (get_option('ctob_enabled', '')) {
            foreach ($this->get_product_ids() as $id) {
                $product = $this->get_eligible_product($id);

                if ($product) {
                    $items[] = $this->prepare_item_data($product);
                }
            }
        }

        $packs = array();

        if (get_option('ctob_pack_enabled', '')) {
            foreach ($this->get_pack_ids() as $id) {
                $product = $this->get_eligible_product($id);

                if ($product) {
                    $packs[] = $product;
                }
            }
        }

        if (! $items && ! $packs) {
            return;
        }

        $this->render_styles();

        if ($items) {
            $this->render_bump_html($items);
        }

        if ($packs) {
            $this->render_pack_html($packs);
        }
    }

    /**
     * Imprime o CSS (escopado em .ctob-bump e .ctob-pack) com as cores salvas.
     * Fica inline junto do HTML porque o bloco é re-renderizado a cada update_checkout.
     */
    private function render_styles()
    {
        $colors = $this->get_colors();
    ?>
        <style>
            .ctob-bump,
            .ctob-pack {
                border-width: 2px;
                border-style: dashed;
                border-radius: 8px;
                padding: 16px;
                margin: 20px 0;
                box-sizing: border-box;
            }

            .ctob-bump {
                border-color: <?php echo esc_html($colors['ctob_color_border']); ?>;
                background: <?php echo esc_html($colors['ctob_color_bg']); ?>;
            }

            .ctob-pack {
                border-color: <?php echo esc_html($colors['ctob_pack_color_border']); ?>;
                background: <?php echo esc_html($colors['ctob_pack_color_bg']); ?>;
            }

            .ctob-bump *,
            .ctob-pack * {
                box-sizing: border-box;
            }

            .ctob-bump-title,
            .ctob-pack-title {
                font-weight: 700;
                font-size: 13px;
                text-transform: uppercase;
                letter-spacing: .03em;
                margin: 0 0 12px;
                color: #8a6800;
            }

            .ctob-bump-message {
                background: #fdecec;
                border: 1px solid #e2a1a1;
                color: #9b2c2c;
                padding: 8px 10px;
                border-radius: 4px;
                font-size: 13px;
                margin: 0 0 12px;
            }

            .ctob-bump-item+.ctob-bump-item {
                border-top: 1px dashed rgba(0, 0, 0, .15);
                margin-top: 14px;
                padding-top: 14px;
            }

            .ctob-bump-product-row {
                display: flex;
                align-items: center;
                gap: 12px;
                margin-bottom: 14px;
            }

            .ctob-bump-thumb {
                width: 64px;
                height: 64px;
                object-fit: cover;
                border-radius: 6px;
                flex-shrink: 0;
            }

            .ctob-bump-info {
                display: flex;
                flex-direction: column;
                gap: 4px;
                min-width: 0;
            }

            .ctob-bump-name {
                font-weight: 600;
                line-height: 1.3;
            }

            .ctob-bump-price {
                color: #555;
                font-size: 14px;
            }

            .ctob-bump-action-row {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 12px;
            }

            .ctob-bump-qty-group {
                display: inline-flex;
                align-items: stretch;
                border: 1px solid #ccc;
                border-radius: 4px;
                overflow: hidden;
                flex-shrink: 0;
            }

            .ctob-bump-qty-group button {
                background: #f7f7f7;
                border: none;
                width: 32px;
                cursor: pointer;
                font-size: 16px;
                line-height: 1;
                color: #333;
            }

            .ctob-bump-qty-group button:hover {
                background: #eee;
            }

            .ctob-bump-qty-input {
                width: 48px;
                text-align: center;
                border: none;
                border-left: 1px solid #ccc;
                border-right: 1px solid #ccc;
                padding: 0;
                font-size: 14px;
                -moz-appearance: textfield;
                appearance: textfield;
            }

            .ctob-bump-qty-input::-webkit-outer-spin-button,
            .ctob-bump-qty-input::-webkit-inner-spin-button {
                -webkit-appearance: none;
                margin: 0;
            }

            .ctob-bump-add-btn {
                white-space: nowrap;
            }

            .ctob-bump-add-btn:disabled {
                opacity: .7;
                cursor: not-allowed;
            }

            <?php if ('' !== $colors['ctob_color_button']) : ?>
            .ctob-bump .ctob-bump-add-btn.button.alt {
                background: <?php echo esc_html($colors['ctob_color_button']); ?> !important;
                border-color: <?php echo esc_html($colors['ctob_color_button']); ?> !important;
                color: <?php echo esc_html($this->contrast_text($colors['ctob_color_button'])); ?> !important;
            }

            <?php endif; ?>
            .ctob-bump-subtotal {
                font-size: 13px;
                color: #555;
                margin-left: auto;
            }

            .ctob-pack-option {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 8px 0;
                cursor: pointer;
                margin: 0;
            }

            .ctob-pack-option input {
                margin: 0;
                flex-shrink: 0;
            }

            .ctob-pack-thumb {
                width: 36px;
                height: 36px;
                object-fit: cover;
                border-radius: 4px;
                flex-shrink: 0;
            }

            .ctob-pack-name {
                font-weight: 600;
            }

            .ctob-pack-price {
                color: #555;
                font-size: 14px;
                margin-left: auto;
            }

            @media (max-width: 480px) {
                .ctob-bump-action-row {
                    flex-direction: column;
                    align-items: flex-start;
                }

                .ctob-bump-subtotal {
                    margin-left: 0;
                }

                .ctob-bump-add-btn {
                    width: 100%;
                }
            }
        </style>
    <?php
    }

    /**
     * Imprime o HTML da box do order bump (uma linha por produto).
     *
     * @param array $items Dados preparados por prepare_item_data().
     */
    private function render_bump_html(array $items)
    {
        $nonce = wp_create_nonce(self::NONCE_ACTION);
    ?>
        <div class="ctob-bump" data-nonce="<?php echo esc_attr($nonce); ?>">
            <p class="ctob-bump-title"><?php echo esc_html__('🎁 Compre também', 'compre-tambem'); ?></p>

            <?php foreach ($items as $data) : ?>
                <?php $product = $data['product']; ?>
                <div class="ctob-bump-item" data-product-id="<?php echo esc_attr($data['product_id']); ?>" data-price="<?php echo esc_attr($data['price_attr']); ?>">
                    <div class="ctob-bump-message" style="display:none;"></div>

                    <div class="ctob-bump-product-row">
                        <img class="ctob-bump-thumb" src="<?php echo esc_url($data['image_url']); ?>" alt="<?php echo esc_attr($product->get_name()); ?>" />
                        <div class="ctob-bump-info">
                            <span class="ctob-bump-name"><?php echo esc_html($product->get_name()); ?></span>
                            <span class="ctob-bump-price"><?php echo wp_kses_post(wc_price($data['price'])); ?></span>
                        </div>
                    </div>

                    <div class="ctob-bump-action-row">
                        <div class="ctob-bump-qty-group">
                            <button type="button" class="ctob-bump-qty-minus" aria-label="<?php esc_attr_e('Diminuir quantidade', 'compre-tambem'); ?>">&minus;</button>
                            <input
                                type="number"
                                class="ctob-bump-qty-input"
                                min="1"
                                max="<?php echo esc_attr($data['max_qty']); ?>"
                                value="<?php echo esc_attr($data['current_qty']); ?>"
                                inputmode="numeric"
                                aria-label="<?php esc_attr_e('Quantidade', 'compre-tambem'); ?>" />
                            <button type="button" class="ctob-bump-qty-plus" aria-label="<?php esc_attr_e('Aumentar quantidade', 'compre-tambem'); ?>">&plus;</button>
                        </div>

                        <button type="button" class="button alt ctob-bump-add-btn"><?php echo esc_html($data['button_label']); ?></button>

                        <span class="ctob-bump-subtotal">
                            <?php esc_html_e('Subtotal:', 'compre-tambem'); ?>
                            <span class="ctob-bump-subtotal-value"><?php echo wp_kses_post(wc_price($data['price'] * $data['current_qty'])); ?></span>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php
    }

    /**
     * Imprime o HTML da box de embalagem (radio buttons).
     *
     * @param WC_Product[] $packs Embalagens elegíveis.
     */
    private function render_pack_html(array $packs)
    {
        $nonce   = wp_create_nonce(self::NONCE_ACTION);
        $current = 0;

        foreach ($packs as $product) {
            if ($this->find_cart_item_key($product->get_id())) {
                $current = $product->get_id();
                break;
            }
        }
    ?>
        <div class="ctob-pack" data-nonce="<?php echo esc_attr($nonce); ?>" data-current="<?php echo esc_attr($current); ?>">
            <p class="ctob-pack-title"><?php echo esc_html__('📦 Embalagem', 'compre-tambem'); ?></p>

            <div class="ctob-bump-message" style="display:none;"></div>

            <label class="ctob-pack-option">
                <input type="radio" class="ctob-pack-radio" name="ctob_pack_choice" value="0" <?php checked(0, $current); ?> />
                <span class="ctob-pack-name"><?php esc_html_e('Sem embalagem', 'compre-tambem'); ?></span>
            </label>

            <?php foreach ($packs as $product) : ?>
                <?php
                $image_id  = $product->get_image_id();
                $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : wc_placeholder_img_src('thumbnail');
                ?>
                <label class="ctob-pack-option">
                    <input type="radio" class="ctob-pack-radio" name="ctob_pack_choice" value="<?php echo esc_attr($product->get_id()); ?>" <?php checked($product->get_id(), $current); ?> />
                    <img class="ctob-pack-thumb" src="<?php echo esc_url($image_url); ?>" alt="" />
                    <span class="ctob-pack-name"><?php echo esc_html($product->get_name()); ?></span>
                    <span class="ctob-pack-price"><?php echo wp_kses_post(wc_price(wc_get_price_to_display($product))); ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    <?php
    }
}
