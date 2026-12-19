# Changelog

Todas as mudanças relevantes do plugin ficam registradas aqui.

## [1.2.0] - 2026-12-19

- **Posição no checkout:** nova opção no painel (seção "Exibição") para escolher onde as ofertas aparecem: acima do botão de finalizar compra (padrão, como antes) ou abaixo dele. Vale para as duas boxes, "Compre também" e embalagem.

## [1.1.1] - 2026-12-07

- Organização interna: o código do plugin foi dividido em arquivos dentro da pasta `includes/`. Nenhuma mudança de comportamento nem de configurações.

## [1.1.0] - 2026-12-07

- **Cores:** novas opções no painel para a cor da borda, do fundo e do botão de adicionar.
- **Vários produtos:** a box "Compre também" agora aceita mais de um produto, cada um com quantidade, botão e subtotal próprios. A lista é editável no painel, com ordenação por arrastar.
- **Embalagem:** nova box no checkout, abaixo do "Compre também", onde o cliente escolhe uma única opção por radio button ("Sem embalagem" ou um dos produtos de embalagem). Tem cores próprias de borda e fundo, e a quantidade é sempre 1.
- **Atualização segura:** quem usava a 1.0.0 mantém o produto já configurado, migrado automaticamente para a nova lista.
- **Mudança:** variações e produtos variáveis não são mais aceitos nas listas, apenas produtos simples. Se o seu produto atual for uma variação, troque-o pelo produto pai ou por um produto simples.

## [1.0.0] - 2026-12-07

Primeira versão publicada.

- Oferta de um único produto adicional (order bump) no checkout do WooCommerce, logo acima do botão de finalizar a compra.
- Seletor de quantidade com subtotal ao vivo, limitado ao estoque do produto.
- Adição ao carrinho sem recarregar a página; se o produto já estiver no carrinho, a quantidade é atualizada.
- Tela de configuração em **WooCommerce → Compre Também** para escolher o produto e ativar a oferta.
- Compatível com o checkout padrão do WooCommerce e com o Fluid Checkout.
- Instruções de instalação no README e zip de instalação anexado a cada release no GitHub.
