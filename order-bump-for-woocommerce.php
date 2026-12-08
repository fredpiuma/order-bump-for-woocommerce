<?php

/**
 * Plugin Name:       Compre Também — Order Bump
 * Plugin URI:        https://www.fredericodecastro.com.br/links
 * Description:       Oferece um único produto adicional (order bump) na página de checkout do WooCommerce. Compatível com o plugin Fluid Checkout.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * Author:            Frederico de Castro
 * Text Domain:       compre-tambem
 * Domain Path:       /languages
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

// Impede acesso direto ao arquivo.
if (! defined('ABSPATH')) {
    exit;
}

define('CTOB_VERSION', '1.0.0');
define('CTOB_PLUGIN_FILE', __FILE__);
define('CTOB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CTOB_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Classe principal do plugin, implementada como singleton.
 * Todos os hooks, options e handlers ficam concentrados aqui
 * para manter o plugin auto-contido em um único arquivo.
 */
final class CTOB_Order_Bump
{

    /**
     * Instância única da classe.
     *
     * @var CTOB_Order_Bump|null
     */
    private static $instance = null;

    /**
     * Nome da action AJAX usada para adicionar/atualizar o bump no carrinho.
     *
     * @var string
     */
    const AJAX_ACTION = 'ctob_add';

    /**
     * Nonce action usada tanto no AJAX do front quanto na verificação de referer.
     *
     * @var string
     */
    const NONCE_ACTION = 'ctob_add_to_cart';

    /**
     * Retorna (criando se necessário) a instância única do plugin.
     *
     * @return CTOB_Order_Bump
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Construtor privado — uso exclusivo via instance().
     */
    private function __construct()
    {
        $this->hooks();
    }

    /**
     * Registra todos os hooks do plugin.
     */
    private function hooks()
    {
        add_action('init', array($this, 'load_textdomain'));

        // Admin.
        add_action('admin_menu', array($this, 'admin_menu'));
        add_action('admin_init', array($this, 'maybe_save_settings'));
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));

        // Frontend / checkout.
        add_action('wp_enqueue_scripts', array($this, 'enqueue_checkout_assets'));
        add_action('woocommerce_review_order_before_submit', array($this, 'render_bump'), 10);

        // AJAX (logado e visitante).
        add_action('wp_ajax_' . self::AJAX_ACTION, array($this, 'ajax_add'));
        add_action('wp_ajax_nopriv_' . self::AJAX_ACTION, array($this, 'ajax_add'));
    }

    /**
     * Carrega o text domain do plugin.
     */
    public function load_textdomain()
    {
        load_plugin_textdomain('compre-tambem', false, dirname(plugin_basename(CTOB_PLUGIN_FILE)) . '/languages');
    }

	/* =========================================================================
	 * ADMIN
	 * ========================================================================= */

    /**
     * Adiciona o submenu "Compre Também" dentro de WooCommerce.
     */
    public function admin_menu()
    {
        add_submenu_page(
            'woocommerce',
            __('Compre Também — Order Bump', 'compre-tambem'),
            __('Compre Também', 'compre-tambem'),
            'manage_woocommerce',
            'ctob-order-bump',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Enfileira os assets necessários para o campo de busca de produtos
     * (wc-product-search / select2) apenas na tela de configurações do plugin.
     *
     * @param string $hook Sufixo da tela atual do admin.
     */
    public function admin_enqueue_scripts($hook)
    {
        if ('woocommerce_page_ctob-order-bump' !== $hook) {
            return;
        }

        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_script('wc-enhanced-select');
    }

    /**
     * Processa o salvamento das configurações (form próprio + nonce).
     */
    public function maybe_save_settings()
    {
        if (! isset($_POST['ctob_settings_submit'])) {
            return;
        }

        if (! isset($_POST['ctob_settings_nonce']) || ! wp_verify_nonce(wp_unslash($_POST['ctob_settings_nonce']), 'ctob_save_settings')) {
            return;
        }

        if (! current_user_can('manage_woocommerce')) {
            return;
        }

        $product_id = isset($_POST['ctob_product_id']) ? absint(wp_unslash($_POST['ctob_product_id'])) : 0;
        $enabled    = isset($_POST['ctob_enabled']) ? '1' : '';

        update_option('ctob_product_id', $product_id);
        update_option('ctob_enabled', $enabled);

        add_action('admin_notices', array($this, 'settings_saved_notice'));
    }

    /**
     * Notice de sucesso exibido após salvar as configurações.
     */
    public function settings_saved_notice()
    {
?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e('Configurações do Compre Também salvas com sucesso.', 'compre-tambem'); ?></p>
        </div>
    <?php
    }

    /**
     * Renderiza a tela de configurações no admin.
     */
    public function render_settings_page()
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }

        $product_id = absint(get_option('ctob_product_id', 0));
        $enabled    = (bool) get_option('ctob_enabled', '');
        $product    = $product_id ? wc_get_product($product_id) : false;
    ?>
        <div class="wrap">
            <h1><?php esc_html_e('Compre Também — Order Bump', 'compre-tambem'); ?></h1>
            <p><?php esc_html_e('Configure o produto adicional que será oferecido na página de checkout.', 'compre-tambem'); ?></p>

            <form method="post" action="">
                <?php wp_nonce_field('ctob_save_settings', 'ctob_settings_nonce'); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="ctob_product_id"><?php esc_html_e('Produto', 'compre-tambem'); ?></label>
                            </th>
                            <td>
                                <select
                                    class="wc-product-search"
                                    id="ctob_product_id"
                                    name="ctob_product_id"
                                    style="width: 50%; min-width: 350px;"
                                    data-placeholder="<?php esc_attr_e('Buscar um produto…', 'compre-tambem'); ?>"
                                    data-action="woocommerce_json_search_products_and_variations"
                                    data-multiple="false">
                                    <?php if ($product) : ?>
                                        <option value="<?php echo esc_attr($product_id); ?>" selected="selected">
                                            <?php echo wp_kses_post($product->get_formatted_name()); ?>
                                        </option>
                                    <?php endif; ?>
                                </select>
                                <p class="description"><?php esc_html_e('Produto que será exibido como oferta adicional no checkout.', 'compre-tambem'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ctob_enabled"><?php esc_html_e('Ativo', 'compre-tambem'); ?></label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" id="ctob_enabled" name="ctob_enabled" value="1" <?php checked($enabled); ?> />
                                    <?php esc_html_e('Exibir a oferta na página de checkout.', 'compre-tambem'); ?>
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button(__('Salvar configurações', 'compre-tambem'), 'primary', 'ctob_settings_submit'); ?>
            </form>
        </div>
    <?php
    }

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
     * Monta o JS inline do checkout usando delegação de eventos, já que o
     * container .ctob-bump é re-renderizado pelo servidor a cada
     * "update_checkout" (WooCommerce/Fluid Checkout recarregam a review order).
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

	function ctobUpdateSubtotal($box) {
		var price = parseFloat($box.attr('data-price')) || 0;
		var qty = parseInt($box.find('.ctob-bump-qty-input').val(), 10) || 1;
		$box.find('.ctob-bump-subtotal-value').text(ctobFormatBRL(price * qty));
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
		ctobUpdateSubtotal($input.closest('.ctob-bump'));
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
		ctobUpdateSubtotal($input.closest('.ctob-bump'));
	});

	$(document).on('input change', '.ctob-bump-qty-input', function () {
		var $input = $(this);
		ctobClampQty($input);
		ctobUpdateSubtotal($input.closest('.ctob-bump'));
	});

	$(document).on('click', '.ctob-bump-add-btn', function (e) {
		e.preventDefault();

		var $btn = $(this);

		if ($btn.prop('disabled')) {
			return;
		}

		var $box = $btn.closest('.ctob-bump');
		var $input = $box.find('.ctob-bump-qty-input');
		var $msg = $box.find('.ctob-bump-message');
		var quantity = ctobClampQty($input);
		var productId = $box.attr('data-product-id');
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

})(jQuery);
JS;

        $replacements = array(
            '__AJAX_URL__'    => esc_url_raw(admin_url('admin-ajax.php')),
            '__AJAX_ACTION__' => self::AJAX_ACTION,
            '__TXT_ADDING__'  => esc_js(__('Adicionando…', 'compre-tambem')),
            '__TXT_ADDED__'   => esc_js(__('✓ Adicionado', 'compre-tambem')),
            '__TXT_ERROR__'   => esc_js(__('Ocorreu um erro. Tente novamente.', 'compre-tambem')),
        );

        return strtr($template, $replacements);
    }

    /**
     * Verifica se o bump deve ser exibido e, em caso positivo, imprime o
     * bloco de CSS inline + HTML da oferta no checkout.
     */
    public function render_bump()
    {
        if (! function_exists('WC') || ! WC()->cart) {
            return;
        }

        if (! get_option('ctob_enabled', '')) {
            return;
        }

        $product_id = absint(get_option('ctob_product_id', 0));

        if (! $product_id) {
            return;
        }

        $product = wc_get_product($product_id);

        if (! $product instanceof WC_Product) {
            return;
        }

        if ('publish' !== get_post_status($product_id)) {
            return;
        }

        if (! $product->is_purchasable() || ! $product->is_in_stock()) {
            return;
        }

        $cart_item_key = $this->find_cart_item_key($product_id);
        $in_cart       = (bool) $cart_item_key;
        $current_qty   = 1;

        if ($in_cart) {
            $cart_item  = WC()->cart->get_cart_item($cart_item_key);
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

        $price       = (float) wc_get_price_to_display($product);
        $price_attr  = number_format($price, wc_get_price_decimals(), '.', '');
        $button_label = $in_cart
            ? __('Atualizar quantidade', 'compre-tambem')
            : __('Adicionar ao pedido', 'compre-tambem');

        $image_id  = $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : wc_placeholder_img_src('thumbnail');

        $this->render_bump_html(
            array(
                'product'      => $product,
                'product_id'   => $product_id,
                'price'        => $price,
                'price_attr'   => $price_attr,
                'current_qty'  => $current_qty,
                'max_qty'      => $max_qty,
                'button_label' => $button_label,
                'image_url'    => $image_url,
            )
        );
    }

    /**
     * Imprime o CSS (escopado em .ctob-bump) e o HTML da oferta.
     *
     * @param array $data Dados preparados por render_bump().
     */
    private function render_bump_html(array $data)
    {
        $product      = $data['product'];
        $product_id   = $data['product_id'];
        $price        = $data['price'];
        $price_attr   = $data['price_attr'];
        $current_qty  = $data['current_qty'];
        $max_qty      = $data['max_qty'];
        $button_label = $data['button_label'];
        $image_url    = $data['image_url'];
        $nonce        = wp_create_nonce(self::NONCE_ACTION);
    ?>
        <style>
            .ctob-bump {
                border: 2px dashed #c9a227;
                border-radius: 8px;
                background: #fdf8ec;
                padding: 16px;
                margin: 20px 0;
                box-sizing: border-box;
            }

            .ctob-bump * {
                box-sizing: border-box;
            }

            .ctob-bump-title {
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

            .ctob-bump-subtotal {
                font-size: 13px;
                color: #555;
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

        <div class="ctob-bump" data-product-id="<?php echo esc_attr($product_id); ?>" data-price="<?php echo esc_attr($price_attr); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <p class="ctob-bump-title"><?php echo esc_html__('🎁 Compre também', 'compre-tambem'); ?></p>

            <div class="ctob-bump-message" style="display:none;"></div>

            <div class="ctob-bump-product-row">
                <img class="ctob-bump-thumb" src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($product->get_name()); ?>" />
                <div class="ctob-bump-info">
                    <span class="ctob-bump-name"><?php echo esc_html($product->get_name()); ?></span>
                    <span class="ctob-bump-price"><?php echo wp_kses_post(wc_price($price)); ?></span>
                </div>
            </div>

            <div class="ctob-bump-action-row">
                <div class="ctob-bump-qty-group">
                    <button type="button" class="ctob-bump-qty-minus" aria-label="<?php esc_attr_e('Diminuir quantidade', 'compre-tambem'); ?>">&minus;</button>
                    <input
                        type="number"
                        class="ctob-bump-qty-input"
                        min="1"
                        max="<?php echo esc_attr($max_qty); ?>"
                        value="<?php echo esc_attr($current_qty); ?>"
                        inputmode="numeric"
                        aria-label="<?php esc_attr_e('Quantidade', 'compre-tambem'); ?>" />
                    <button type="button" class="ctob-bump-qty-plus" aria-label="<?php esc_attr_e('Aumentar quantidade', 'compre-tambem'); ?>">&plus;</button>
                </div>

                <button type="button" class="button alt ctob-bump-add-btn"><?php echo esc_html($button_label); ?></button>

                <span class="ctob-bump-subtotal">
                    <?php esc_html_e('Subtotal:', 'compre-tambem'); ?>
                    <span class="ctob-bump-subtotal-value"><?php echo wp_kses_post(wc_price($price * $current_qty)); ?></span>
                </span>
            </div>
        </div>
        <?php
    }

	/* =========================================================================
	 * AJAX
	 * ========================================================================= */

    /**
     * Handler AJAX: adiciona o produto do bump ao carrinho ou atualiza sua
     * quantidade caso já esteja presente.
     */
    public function ajax_add()
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        if (! function_exists('WC') || ! WC()->cart) {
            wp_send_json_error(array('message' => __('Carrinho indisponível.', 'compre-tambem')));
        }

        if (! get_option('ctob_enabled', '')) {
            wp_send_json_error(array('message' => __('Esta oferta não está mais disponível.', 'compre-tambem')));
        }

        $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        $quantity   = isset($_POST['quantity']) ? absint(wp_unslash($_POST['quantity'])) : 0;

        if ($quantity < 1) {
            $quantity = 1;
        }

        // O produto solicitado precisa ser exatamente o produto configurado no admin.
        $configured_id = absint(get_option('ctob_product_id', 0));

        if (! $configured_id || $product_id !== $configured_id) {
            wp_send_json_error(array('message' => __('Produto inválido.', 'compre-tambem')));
        }

        $product = wc_get_product($product_id);

        if (! $product instanceof WC_Product || 'publish' !== get_post_status($product_id) || ! $product->is_purchasable()) {
            wp_send_json_error(array('message' => __('Este produto não está disponível.', 'compre-tambem')));
        }

        if (! $product->is_in_stock()) {
            wp_send_json_error(array('message' => __('Produto sem estoque.', 'compre-tambem')));
        }

        if ($product->managing_stock() && ! $product->backorders_allowed()) {
            $stock = $product->get_stock_quantity();

            if (null !== $stock && $quantity > $stock) {
                wp_send_json_error(
                    array(
                        /* translators: %d: quantidade disponível em estoque. */
                        'message' => sprintf(__('Apenas %d unidade(s) disponível(is) em estoque.', 'compre-tambem'), absint($stock)),
                    )
                );
            }
        }

        $cart_item_key = $this->find_cart_item_key($product_id);

        if ($cart_item_key) {
            $updated = WC()->cart->set_quantity($cart_item_key, $quantity, true);

            if (! $updated) {
                wp_send_json_error(array('message' => __('Não foi possível atualizar a quantidade.', 'compre-tambem')));
            }
        } else {
            $added = WC()->cart->add_to_cart($product_id, $quantity, 0, array(), array('ctob_bump' => true));

            if (! $added) {
                wp_send_json_error(array('message' => __('Não foi possível adicionar o produto ao carrinho.', 'compre-tambem')));
            }
        }

        wp_send_json_success(array('message' => __('Produto adicionado ao pedido.', 'compre-tambem')));
    }

    /**
     * Procura no carrinho um item que corresponda ao product_id informado.
     *
     * @param int $product_id ID do produto.
     * @return string|false Chave do item no carrinho ou false se não encontrado.
     */
    private function find_cart_item_key($product_id)
    {
        if (! function_exists('WC') || ! WC()->cart) {
            return false;
        }

        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            if (absint($cart_item['product_id']) === absint($product_id)) {
                return $cart_item_key;
            }
        }

        return false;
    }
}

/**
 * Verifica se o WooCommerce está ativo. Se não estiver, exibe um admin
 * notice e não inicializa nenhuma outra parte do plugin.
 */
function ctob_check_woocommerce_and_init()
{
    if (! class_exists('WooCommerce')) {
        add_action(
            'admin_notices',
            function () {
        ?>
            <div class="notice notice-error">
                <p>
                    <?php
                    echo esc_html__('O plugin "Compre Também — Order Bump" requer o WooCommerce ativo para funcionar.', 'compre-tambem');
                    ?>
                </p>
            </div>
<?php
            }
        );

        return;
    }

    CTOB_Order_Bump::instance();
}
add_action('plugins_loaded', 'ctob_check_woocommerce_and_init');
