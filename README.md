# Compre Também — Order Bump para WooCommerce

Oferece produtos adicionais (order bump) e opções de embalagem na página de checkout do WooCommerce. O cliente escolhe a quantidade e adiciona o produto ao pedido sem sair do checkout, e os totais são recalculados na hora. Borda, fundo e botão têm cores configuráveis. Compatível com o checkout padrão do WooCommerce e com o plugin [Fluid Checkout](https://wordpress.org/plugins/fluid-checkout/).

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

Acesse **WooCommerce → Compre Também**. A tela tem duas seções.

### Compre também

1. Marque **Ativo**.
2. Em **Produtos**, clique em **+ Adicionar produto** e busque cada produto. Arraste para mudar a ordem. Todos aparecem na mesma box, cada um com quantidade e botão próprios.
3. Escolha a **cor da borda**, do **fundo** e do **botão** (botão vazio usa a cor do tema).

### Embalagem

1. Marque **Ativo**.
2. Em **Produtos de embalagem**, adicione as opções (ex.: "Embalagem comum" e "Embalagem premium"). Os nomes vêm do cadastro do produto.
3. Escolha a cor da borda e do fundo.

No checkout, o cliente vê a opção **Sem embalagem** mais uma opção por produto, em radio buttons, e só pode escolher uma. A quantidade da embalagem é sempre 1.

Só produtos simples são aceitos: variações e produtos variáveis não aparecem na busca. Um produto não pode estar nas duas listas. As ofertas ficam logo acima do botão de finalizar a compra (primeiro o "Compre também", depois a embalagem); na seção "Exibição" do painel dá para colocá-las abaixo do botão e não são exibidas para produto não publicado, que não possa ser comprado ou sem estoque. A quantidade máxima respeita o estoque. Se o produto já estiver no carrinho, o botão passa a atualizar a quantidade.

Quem atualiza da versão 1.0.0 não perde o produto já configurado: ele é migrado para a nova lista automaticamente.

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
