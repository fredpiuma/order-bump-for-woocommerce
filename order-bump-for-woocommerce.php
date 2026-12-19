<?php

/**
 * Plugin Name:       Compre Também — Order Bump
 * Plugin URI:        https://www.fredericodecastro.com.br/links
 * Description:       Oferece produtos adicionais (order bump) e opções de embalagem na página de checkout do WooCommerce, com cores personalizáveis. Compatível com o plugin Fluid Checkout.
 * Version:           1.2.0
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

define('CTOB_VERSION', '1.2.0');
define('CTOB_PLUGIN_FILE', __FILE__);
define('CTOB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CTOB_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once CTOB_PLUGIN_DIR . 'includes/trait-ctob-settings.php';
require_once CTOB_PLUGIN_DIR . 'includes/trait-ctob-admin.php';
require_once CTOB_PLUGIN_DIR . 'includes/trait-ctob-frontend.php';
require_once CTOB_PLUGIN_DIR . 'includes/trait-ctob-ajax.php';

/**
 * Classe principal do plugin, implementada como singleton.
 * Constantes, bootstrap e hooks ficam aqui; a lógica fica nos traits
 * de includes/ (settings, admin, frontend, ajax).
 */
final class CTOB_Order_Bump
{
    use CTOB_Settings_Trait;
    use CTOB_Admin_Trait;
    use CTOB_Frontend_Trait;
    use CTOB_Ajax_Trait;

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
        // Acima (padrão) ou abaixo do botão de finalizar compra, conforme a configuração.
        add_action('woocommerce_review_order_' . $this->get_position(), array($this, 'render_bump'), 10);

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
