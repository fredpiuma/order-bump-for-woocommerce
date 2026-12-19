<?php

/**
 * Options, cores, migração e regras de elegibilidade dos produtos.
 *
 * Trait usado por CTOB_Order_Bump (order-bump-for-woocommerce.php).
 */

// Impede acesso direto ao arquivo.
if (! defined('ABSPATH')) {
    exit;
}

trait CTOB_Settings_Trait
{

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
     * Posições aceitas para as boxes no checkout. A chave é o sufixo do hook
     * woocommerce_review_order_{chave}; a primeira é o padrão.
     *
     * @return array
     */
    private function get_positions()
    {
        return array(
            'before_submit' => __('Acima do botão de finalizar compra (padrão)', 'compre-tambem'),
            'after_submit'  => __('Abaixo do botão de finalizar compra', 'compre-tambem'),
        );
    }

    /**
     * Posição salva, com fallback para o padrão (acima do botão).
     *
     * @return string
     */
    private function get_position()
    {
        $position = (string) get_option('ctob_position', 'before_submit');

        return array_key_exists($position, $this->get_positions()) ? $position : 'before_submit';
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
}
