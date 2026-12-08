<?php

/**
 * Plugin Name:       Compre Também — Order Bump
 * Plugin URI:        https://www.fredericodecastro.com.br/links
 * Description:       Oferece produtos adicionais (order bump) e opções de embalagem na página de checkout do WooCommerce, com cores personalizáveis. Compatível com o plugin Fluid Checkout.
 * Version:           1.1.0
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

define('CTOB_VERSION', '1.1.0');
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
     * Nome da action AJAX usada para adicionar/atualizar um bump no carrinho.
     *
     * @var string
     */
    const AJAX_ACTION = 'ctob_add';

    /**
     * Nome da action AJAX usada para escolher a embalagem.
     *
     * @var string
     */
    const AJAX_PACK_ACTION = 'ctob_set_pack';

    /**
     * Nonce action usada tanto no AJAX do front quanto na verificação de referer.
     *
     * @var string
     */
    const NONCE_ACTION = 'ctob_add_to_cart';

    /**
     * Versão atual do esquema de options (2 = listas de produtos).
     *
     * @var int
     */
    const SCHEMA_VERSION = 2;

    /**
     * Indica, após salvar, se algum produto estava nas duas listas.
     *
     * @var bool
     */
    private $overlap_removed = false;

    /**
     * Indica, após salvar, se algum produto não suportado foi descartado.
     *
     * @var bool
     */
    private $unsupported_removed = false;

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

        // A embalagem é sempre vendida em quantidade 1.
        add_filter('woocommerce_is_sold_individually', array($this, 'pack_sold_individually'), 10, 2);

        // AJAX (logado e visitante).
        add_action('wp_ajax_' . self::AJAX_ACTION, array($this, 'ajax_add'));
        add_action('wp_ajax_nopriv_' . self::AJAX_ACTION, array($this, 'ajax_add'));
        add_action('wp_ajax_' . self::AJAX_PACK_ACTION, array($this, 'ajax_set_pack'));
        add_action('wp_ajax_nopriv_' . self::AJAX_PACK_ACTION, array($this, 'ajax_set_pack'));
    }

    /**
     * Carrega o text domain do plugin.
     */
    public function load_textdomain()
    {
        load_plugin_textdomain('compre-tambem', false, dirname(plugin_basename(CTOB_PLUGIN_FILE)) . '/languages');
    }

	/* =========================================================================
	 * OPTIONS / MIGRAÇÃO
	 * ========================================================================= */

    /**
     * Migra as options da versão 1.0.0 (um único produto em ctob_product_id)
     * para a lista atual (ctob_product_ids). Roda em plugins_loaded, e não na
     * ativação, porque atualizar pelo zip ou pelo WP-CLI não dispara a ativação.
     * A option antiga só é apagada depois que a nova foi gravada.
     */
    public static function maybe_migrate()
    {
        if ((int) get_option('ctob_schema_version', 1) >= self::SCHEMA_VERSION) {
            return;
        }

        $legacy = absint(get_option('ctob_product_id', 0));

        if ($legacy > 0 && null === get_option('ctob_product_ids', null)) {
            update_option('ctob_product_ids', array($legacy));

            $saved = get_option('ctob_product_ids', array());

            if (! is_array($saved) || ! in_array($legacy, array_map('absint', $saved), true)) {
                // Não conseguiu gravar: mantém a option antiga e tenta de novo na próxima carga.
                return;
            }
        }

        update_option('ctob_schema_version', self::SCHEMA_VERSION);
        delete_option('ctob_product_id');
    }

    /**
     * Normaliza uma lista de IDs: inteiros positivos, sem repetição.
     *
     * @param mixed $ids Valor bruto.
     * @return int[]
     */
    private function clean_ids($ids)
    {
        if (! is_array($ids)) {
            return array();
        }

        return array_values(array_unique(array_filter(array_map('absint', $ids))));
    }

    /**
     * IDs dos produtos do order bump (sem os que estão na embalagem).
     *
     * @return int[]
     */
    private function get_product_ids()
    {
        $ids = $this->clean_ids(get_option('ctob_product_ids', array()));

        return array_values(array_diff($ids, $this->get_pack_ids()));
    }

    /**
     * IDs dos produtos de embalagem.
     *
     * @return int[]
     */
    private function get_pack_ids()
    {
        return $this->clean_ids(get_option('ctob_pack_ids', array()));
    }

    /**
     * Cores padrão (iguais às da versão 1.0.0).
     *
     * @return array
     */
    private function default_colors()
    {
        return array(
            'ctob_color_border'      => '#c9a227',
            'ctob_color_bg'          => '#fdf8ec',
            'ctob_color_button'      => '',
            'ctob_pack_color_border' => '#c9a227',
            'ctob_pack_color_bg'     => '#fdf8ec',
        );
    }

    /**
     * Cores salvas, com fallback para o padrão.
     *
     * @return array
     */
    private function get_colors()
    {
        $colors = array();

        foreach ($this->default_colors() as $key => $default) {
            $value        = sanitize_hex_color((string) get_option($key, $default));
            $colors[$key] = $value ? $value : $default;
        }

        return $colors;
    }

    /**
     * Escolhe preto ou branco para o texto sobre a cor informada.
     *
     * @param string $hex Cor no formato #rgb ou #rrggbb.
     * @return string
     */
    private function contrast_text($hex)
    {
        $hex = ltrim($hex, '#');

        if (3 === strlen($hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        return ((0.299 * $r + 0.587 * $g + 0.114 * $b) / 255) > 0.6 ? '#111111' : '#ffffff';
    }

    /**
     * Só produtos que vão direto ao carrinho são aceitos: variações e
     * produtos variáveis ficam de fora.
     *
     * @param WC_Product $product Produto.
     * @return bool
     */
    private function is_supported_product($product)
    {
        return $product instanceof WC_Product && ! $product->is_type(array('variation', 'variable'));
    }

    /**
     * Devolve o produto se ele pode ser oferecido agora (publicado, suportado,
     * comprável e em estoque). Regra única usada pelo render e pelo AJAX.
     *
     * @param int $product_id ID do produto.
     * @return WC_Product|false
     */
    private function get_eligible_product($product_id)
    {
        $product_id = absint($product_id);

        if (! $product_id) {
            return false;
        }

        $product = wc_get_product($product_id);

        if (! $this->is_supported_product($product)) {
            return false;
        }

        if ('publish' !== get_post_status($product_id)) {
            return false;
        }

        if (! $product->is_purchasable() || ! $product->is_in_stock()) {
            return false;
        }

        return $product;
    }

    /**
     * Filtro: embalagem não permite alterar a quantidade (sempre 1).
     *
     * @param bool       $sold    Valor atual.
     * @param WC_Product $product Produto.
     * @return bool
     */
    public function pack_sold_individually($sold, $product)
    {
        if ($sold || ! get_option('ctob_pack_enabled', '')) {
            return $sold;
        }

        if ($product instanceof WC_Product && in_array($product->get_id(), $this->get_pack_ids(), true)) {
            return true;
        }

        return $sold;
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
     * Enfileira os assets da tela de configurações (busca de produtos do WC,
     * ordenação e seletor de cor) apenas nessa tela.
     *
     * @param string $hook Sufixo da tela atual do admin.
     */
    public function admin_enqueue_scripts($hook)
    {
        if ('woocommerce_page_ctob-order-bump' !== $hook) {
            return;
        }

        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_script('jquery-ui-sortable');
        wp_enqueue_script('wp-color-picker');

        wp_add_inline_script('wc-enhanced-select', $this->get_admin_inline_js());
    }

    /**
     * JS inline da tela de configurações: repetidor de produtos, ordenação
     * e seletor de cor.
     *
     * @return string
     */
    private function get_admin_inline_js()
    {
        return <<<'JS'
jQuery(function ($) {
	'use strict';

	$('.ctob-color').wpColorPicker();

	if ($.fn.sortable) {
		$('.ctob-repeater-rows').sortable({ handle: '.ctob-handle', axis: 'y' });
	}

	$(document).on('click', '.ctob-repeater-add', function (e) {
		e.preventDefault();
		var $repeater = $(this).closest('.ctob-repeater');
		$repeater.find('.ctob-repeater-rows').append($repeater.find('.ctob-repeater-tpl').html());
		$(document.body).trigger('wc-enhanced-select-init');
	});

	$(document).on('click', '.ctob-repeater-remove', function (e) {
		e.preventDefault();
		$(this).closest('.ctob-repeater-row').remove();
	});
});
JS;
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

        $product_ids = $this->clean_ids(isset($_POST['ctob_product_ids']) ? wp_unslash($_POST['ctob_product_ids']) : array());
        $pack_ids    = $this->clean_ids(isset($_POST['ctob_pack_ids']) ? wp_unslash($_POST['ctob_pack_ids']) : array());

        // Descarta variações e produtos variáveis.
        foreach (array('product_ids', 'pack_ids') as $var) {
            $kept = array();

            foreach ($$var as $id) {
                if ($this->is_supported_product(wc_get_product($id))) {
                    $kept[] = $id;
                } else {
                    $this->unsupported_removed = true;
                }
            }

            $$var = $kept;
        }

        // Um produto não pode estar nas duas listas: a embalagem vence.
        $clean_product_ids = array_values(array_diff($product_ids, $pack_ids));

        if (count($clean_product_ids) !== count($product_ids)) {
            $this->overlap_removed = true;
        }

        update_option('ctob_product_ids', $clean_product_ids);
        update_option('ctob_pack_ids', $pack_ids);
        update_option('ctob_enabled', isset($_POST['ctob_enabled']) ? '1' : '');
        update_option('ctob_pack_enabled', isset($_POST['ctob_pack_enabled']) ? '1' : '');

        foreach ($this->default_colors() as $key => $default) {
            $value = isset($_POST[$key]) ? sanitize_hex_color(wp_unslash($_POST[$key])) : '';
            update_option($key, $value ? $value : $default);
        }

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
            <?php if ($this->overlap_removed) : ?>
                <p><?php esc_html_e('Um produto estava nas duas listas e foi mantido só na embalagem.', 'compre-tambem'); ?></p>
            <?php endif; ?>
            <?php if ($this->unsupported_removed) : ?>
                <p><?php esc_html_e('Variações e produtos variáveis não são aceitos e foram removidos das listas.', 'compre-tambem'); ?></p>
            <?php endif; ?>
        </div>
    <?php
    }

    /**
     * Imprime uma linha do repetidor de produtos.
     *
     * @param string $name       Nome do campo (sem os colchetes).
     * @param int    $product_id ID do produto (0 para linha vazia).
     */
    private function render_repeater_row($name, $product_id)
    {
        $product = $product_id ? wc_get_product($product_id) : false;
    ?>
        <div class="ctob-repeater-row" style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
            <span class="ctob-handle dashicons dashicons-menu" style="cursor:move;color:#888;" title="<?php esc_attr_e('Arraste para reordenar', 'compre-tambem'); ?>"></span>
            <select
                class="wc-product-search"
                name="<?php echo esc_attr($name); ?>[]"
                style="width: 50%; min-width: 350px;"
                data-placeholder="<?php esc_attr_e('Buscar um produto…', 'compre-tambem'); ?>"
                data-action="woocommerce_json_search_products"
                data-exclude_type="variable"
                data-multiple="false">
                <?php if ($product) : ?>
                    <option value="<?php echo esc_attr($product_id); ?>" selected="selected">
                        <?php echo wp_kses_post($product->get_formatted_name()); ?>
                    </option>
                <?php endif; ?>
            </select>
            <a href="#" class="button ctob-repeater-remove"><?php esc_html_e('Remover', 'compre-tambem'); ?></a>
            <?php if ($product && ! $this->is_supported_product($product)) : ?>
                <span style="color:#b32d2e;"><?php esc_html_e('Variações não são aceitas. Troque pelo produto pai ou por um produto simples.', 'compre-tambem'); ?></span>
            <?php endif; ?>
        </div>
    <?php
    }

    /**
     * Imprime um repetidor de produtos (linhas + botão de adicionar).
     *
     * @param string $name Nome do campo (sem os colchetes).
     * @param int[]  $ids  IDs já salvos.
     */
    private function render_repeater($name, array $ids)
    {
        ob_start();
        $this->render_repeater_row($name, 0);
        $template = ob_get_clean();
    ?>
        <div class="ctob-repeater">
            <div class="ctob-repeater-rows">
                <?php
                foreach ($ids as $id) {
                    $this->render_repeater_row($name, $id);
                }
                ?>
            </div>
            <script type="text/html" class="ctob-repeater-tpl"><?php echo $template; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML gerado e escapado por render_repeater_row().
                                                                ?></script>
            <p><a href="#" class="button ctob-repeater-add"><?php esc_html_e('+ Adicionar produto', 'compre-tambem'); ?></a></p>
        </div>
    <?php
    }

    /**
     * Imprime um campo de cor.
     *
     * @param string $key   Nome da option.
     * @param string $label Rótulo.
     * @param string $help  Texto de ajuda.
     */
    private function render_color_row($key, $label, $help = '')
    {
        $colors  = $this->get_colors();
        $default = $this->default_colors();
        $value   = $colors[$key];
    ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <input
                    type="text"
                    class="ctob-color"
                    id="<?php echo esc_attr($key); ?>"
                    name="<?php echo esc_attr($key); ?>"
                    value="<?php echo esc_attr($value); ?>"
                    <?php if ('' !== $default[$key]) : ?>data-default-color="<?php echo esc_attr($default[$key]); ?>" <?php endif; ?> />
                <?php if ($help) : ?>
                    <p class="description"><?php echo esc_html($help); ?></p>
                <?php endif; ?>
            </td>
        </tr>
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

        $enabled      = (bool) get_option('ctob_enabled', '');
        $pack_enabled = (bool) get_option('ctob_pack_enabled', '');
        $product_ids  = $this->clean_ids(get_option('ctob_product_ids', array()));
        $pack_ids     = $this->get_pack_ids();
    ?>
        <div class="wrap">
            <h1><?php esc_html_e('Compre Também — Order Bump', 'compre-tambem'); ?></h1>

            <form method="post" action="">
                <?php wp_nonce_field('ctob_save_settings', 'ctob_settings_nonce'); ?>

                <h2><?php esc_html_e('Compre também', 'compre-tambem'); ?></h2>
                <p><?php esc_html_e('Produtos adicionais oferecidos na página de checkout, cada um com quantidade e botão próprios.', 'compre-tambem'); ?></p>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e('Ativo', 'compre-tambem'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ctob_enabled" value="1" <?php checked($enabled); ?> />
                                    <?php esc_html_e('Exibir a oferta na página de checkout.', 'compre-tambem'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Produtos', 'compre-tambem'); ?></th>
                            <td>
                                <?php $this->render_repeater('ctob_product_ids', $product_ids); ?>
                                <p class="description"><?php esc_html_e('Arraste para mudar a ordem. Só produtos simples: variações não são aceitas.', 'compre-tambem'); ?></p>
                            </td>
                        </tr>
                        <?php
                        $this->render_color_row('ctob_color_border', __('Cor da borda', 'compre-tambem'));
                        $this->render_color_row('ctob_color_bg', __('Cor do fundo', 'compre-tambem'));
                        $this->render_color_row('ctob_color_button', __('Cor do botão', 'compre-tambem'), __('Deixe vazio para usar a cor do botão do tema.', 'compre-tambem'));
                        ?>
                    </tbody>
                </table>

                <hr />

                <h2><?php esc_html_e('Embalagem', 'compre-tambem'); ?></h2>
                <p><?php esc_html_e('O cliente escolhe uma única opção (ou nenhuma). Os nomes vêm do cadastro dos produtos, e a quantidade é sempre 1.', 'compre-tambem'); ?></p>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e('Ativo', 'compre-tambem'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="ctob_pack_enabled" value="1" <?php checked($pack_enabled); ?> />
                                    <?php esc_html_e('Exibir a escolha de embalagem na página de checkout.', 'compre-tambem'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Produtos de embalagem', 'compre-tambem'); ?></th>
                            <td>
                                <?php $this->render_repeater('ctob_pack_ids', $pack_ids); ?>
                                <p class="description"><?php esc_html_e('Cada produto vira uma opção. A opção "Sem embalagem" é adicionada automaticamente. Um produto não pode estar nas duas listas.', 'compre-tambem'); ?></p>
                            </td>
                        </tr>
                        <?php
                        $this->render_color_row('ctob_pack_color_border', __('Cor da borda', 'compre-tambem'));
                        $this->render_color_row('ctob_pack_color_bg', __('Cor do fundo', 'compre-tambem'));
                        ?>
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
     * Imprime o CSS e as boxes (order bump e, depois, embalagem) no checkout.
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

	/* =========================================================================
	 * AJAX
	 * ========================================================================= */

    /**
     * Handler AJAX: adiciona um produto do bump ao carrinho ou atualiza sua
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

        // O produto solicitado precisa estar na lista configurada no admin.
        if (! $product_id || ! in_array($product_id, $this->get_product_ids(), true)) {
            wp_send_json_error(array('message' => __('Produto inválido.', 'compre-tambem')));
        }

        $product = $this->get_eligible_product($product_id);

        if (! $product) {
            wp_send_json_error(array('message' => __('Este produto não está disponível.', 'compre-tambem')));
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
     * Handler AJAX: define a embalagem do pedido. product_id 0 remove qualquer
     * embalagem. Só uma embalagem pode ficar no carrinho — isso é garantido aqui.
     */
    public function ajax_set_pack()
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        if (! function_exists('WC') || ! WC()->cart) {
            wp_send_json_error(array('message' => __('Carrinho indisponível.', 'compre-tambem')));
        }

        if (! get_option('ctob_pack_enabled', '')) {
            wp_send_json_error(array('message' => __('Esta opção não está mais disponível.', 'compre-tambem')));
        }

        $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        $pack_ids   = $this->get_pack_ids();

        if ($product_id) {
            if (! in_array($product_id, $pack_ids, true)) {
                wp_send_json_error(array('message' => __('Produto inválido.', 'compre-tambem')));
            }

            if (! $this->get_eligible_product($product_id)) {
                wp_send_json_error(array('message' => __('Esta embalagem não está disponível.', 'compre-tambem')));
            }
        }

        $chosen_key = false;

        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            $item_product_id = absint($cart_item['product_id']);
            $is_pack         = in_array($item_product_id, $pack_ids, true) || ! empty($cart_item['ctob_pack']);

            if (! $is_pack) {
                continue;
            }

            if ($product_id && $item_product_id === $product_id && ! $chosen_key) {
                $chosen_key = $cart_item_key;
                continue;
            }

            WC()->cart->remove_cart_item($cart_item_key);
        }

        if ($product_id) {
            if ($chosen_key) {
                if (1 !== absint(WC()->cart->get_cart_item($chosen_key)['quantity'])) {
                    WC()->cart->set_quantity($chosen_key, 1, true);
                }
            } else {
                $added = WC()->cart->add_to_cart($product_id, 1, 0, array(), array('ctob_pack' => true));

                if (! $added) {
                    wp_send_json_error(array('message' => __('Não foi possível adicionar a embalagem ao carrinho.', 'compre-tambem')));
                }
            }
        }

        wp_send_json_success(array('message' => __('Embalagem atualizada.', 'compre-tambem')));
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
 * Migra as options antigas e verifica se o WooCommerce está ativo. Se não
 * estiver, exibe um admin notice e não inicializa nenhuma outra parte do plugin.
 */
function ctob_check_woocommerce_and_init()
{
    // Só mexe em options, então roda mesmo sem o WooCommerce.
    CTOB_Order_Bump::maybe_migrate();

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
