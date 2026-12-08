# Compre Também — Order Bump para WooCommerce

Oferece um único produto adicional (order bump) na página de checkout do WooCommerce. O cliente escolhe a quantidade e adiciona o produto ao pedido sem sair do checkout, e os totais são recalculados na hora. Compatível com o checkout padrão do WooCommerce e com o plugin [Fluid Checkout](https://wordpress.org/plugins/fluid-checkout/).

## Instalação

**[Baixar o plugin (zip da última versão)](https://github.com/fredpiuma/order-bump-for-woocommerce/releases/latest/download/order-bump-for-woocommerce.zip)**

Esse zip tem só os arquivos do plugin. Não use o "Source code (zip)" do GitHub para instalar: ele traz arquivos de desenvolvimento e a pasta fica com o nome errado.

### Pelo painel do WordPress

1. Baixe o zip pelo link acima.
2. Em **Plugins → Adicionar novo → Enviar plugin**, escolha o arquivo e clique em **Instalar agora**.
3. Ative o **Compre Também — Order Bump**.

Para atualizar, envie o zip da versão nova da mesma forma e confirme a substituição da versão instalada.

### Pelo WP-CLI

```bash
wp plugin install https://github.com/fredpiuma/order-bump-for-woocommerce/releases/latest/download/order-bump-for-woocommerce.zip --force --activate
```

O mesmo comando instala e atualiza: o `--force` substitui a versão instalada pela última, já que o plugin não tem atualização automática pelo painel.

Requer WordPress 5.8+, PHP 7.4+ e WooCommerce 6.0+ ativo.

## Configuração

1. Acesse **WooCommerce → Compre Também**.
2. Busque e selecione o produto que será oferecido no checkout.
3. Marque **Ativo** e clique em **Salvar configurações**.

A oferta aparece logo acima do botão de finalizar a compra. Ela não é exibida se o produto não estiver publicado, não puder ser comprado ou estiver sem estoque. A quantidade máxima respeita o estoque do produto. Se o produto já estiver no carrinho, o botão passa a atualizar a quantidade.

## Notas de versão

Veja o [CHANGELOG.md](CHANGELOG.md).

---

### Precisa de uma solução sob medida para a sua loja?

Desenvolvo plugins, integrações e melhorias para WordPress e WooCommerce, do checkout ao pós-venda. Me conte o que você precisa e vamos encontrar o melhor caminho para o seu projeto.

**Frederico de Castro** · Senior Web Developer & Software Architect

[![Fale comigo no WhatsApp](https://img.shields.io/badge/Fale_comigo_no_WhatsApp-25D366?style=for-the-badge&logo=whatsapp&logoColor=white)](https://wa.me/5511914636944)
[![E-mail](https://img.shields.io/badge/E--mail-D14836?style=for-the-badge&logo=gmail&logoColor=white)](mailto:contato@fredericodecastro.com.br)
[![Site](https://img.shields.io/badge/Site-1F2937?style=for-the-badge&logo=googlechrome&logoColor=white)](https://www.fredericodecastro.com.br/links/)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-0A66C2?style=for-the-badge)](https://www.linkedin.com/in/fredericodecastro/)
[![Telegram](https://img.shields.io/badge/Telegram-2CA5E0?style=for-the-badge&logo=telegram&logoColor=white)](https://t.me/fredericomdecastro)
