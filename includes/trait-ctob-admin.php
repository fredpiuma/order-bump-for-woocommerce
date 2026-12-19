<?php

/**
 * Tela de configurações do admin (repetidores, cores, salvamento).
 *
 * Trait usado por CTOB_Order_Bump (order-bump-for-woocommerce.php).
 */

// Impede acesso direto ao arquivo.
if (! defined('ABSPATH')) {
    exit;
}

trait CTOB_Admin_Trait
{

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

        $position = isset($_POST['ctob_position']) ? sanitize_key(wp_unslash($_POST['ctob_position'])) : '';
        update_option('ctob_position', array_key_exists($position, $this->get_positions()) ? $position : 'before_submit');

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
        $position     = $this->get_position();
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

                <hr />

                <h2><?php esc_html_e('Exibição', 'compre-tambem'); ?></h2>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="ctob_position"><?php esc_html_e('Posição no checkout', 'compre-tambem'); ?></label></th>
                            <td>
                                <select id="ctob_position" name="ctob_position">
                                    <?php foreach ($this->get_positions() as $key => $label) : ?>
                                        <option value="<?php echo esc_attr($key); ?>" <?php selected($position, $key); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e('Vale para as duas boxes ("Compre também" e embalagem), que aparecem sempre nessa ordem.', 'compre-tambem'); ?></p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button(__('Salvar configurações', 'compre-tambem'), 'primary', 'ctob_settings_submit'); ?>
            </form>
        </div>
    <?php
    }
}
