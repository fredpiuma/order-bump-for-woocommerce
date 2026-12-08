<?php

/**
 * Handlers AJAX do bump e da embalagem, e busca de itens no carrinho.
 *
 * Trait usado por CTOB_Order_Bump (order-bump-for-woocommerce.php).
 */

// Impede acesso direto ao arquivo.
if (! defined('ABSPATH')) {
    exit;
}

trait CTOB_Ajax_Trait
{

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
