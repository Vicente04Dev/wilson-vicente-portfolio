# Wilson Vicente — Portfolio

Site profissional de Wilson Vicente, web designer e desenvolvedor full-stack em Luanda, Angola.

Feito apenas com **HTML, CSS e JavaScript**: sem frameworks, sem dependências e sem passo de compilação.

## Ver o site localmente

Abra o `index.html` com duplo clique. Para testar como num servidor real (página 404, `robots.txt`, etc.), use qualquer servidor estático, por exemplo:

```sh
php -S localhost:8000
```

## Estrutura

```
index.html            Página principal (conteúdo, SEO e dados estruturados)
404.html              Página de erro
css/styles.css        Estilos, organizados por secções; cores do tema escuro e claro no topo
js/main.js            Tema, menu, filtro do portfólio, FAQ e formulário de contacto
api/contacto.php      Envio do formulário pelo Resend (a chave fica fora do site)
assets/portfolio/     Capturas dos projectos (WebP)
assets/og-image.jpg   Imagem de partilha em redes sociais e WhatsApp
favicon.*, icon-*.png, apple-touch-icon.png, site.webmanifest
robots.txt, sitemap.xml, llms.txt
```

## Ligações dos projectos

Cada projecto do portfólio tem uma ligação "Visitar site" (`class="project-link"` no `index.html`). As que ainda têm `href="#"` ficam escondidas; basta trocar o `#` pelo endereço do site para a ligação aparecer.

## Clientes e parceiros

Os logótipos originais estão em `assets/parceiros/originais/`. O site usa as versões em `assets/parceiros/*.webp`: monocromáticas (preto com transparência), recortadas e sem slogans pequenos, para ficarem uniformes e mudarem de cor com o tema (no tema escuro são invertidas para branco).

Para acrescentar um cliente: criar o `.webp` no mesmo formato e copiar um `<li class="logo">` nas duas listas da secção `#clientes` (a segunda é a cópia usada no movimento contínuo, com `alt=""`). O `--h` define a altura do logótipo: logótipos largos ficam mais baixos e logótipos estreitos mais altos, para terem o mesmo peso visual.

## Depoimentos

Os depoimentos da secção `#depoimentos` são **fictícios** (exemplos). Substitua-os por depoimentos reais, com autorização dos clientes, antes de divulgar o site. Não os acrescente aos dados estruturados (JSON-LD): o Google penaliza avaliações que não sejam verificáveis.

## Formulário de contacto (Resend)

O formulário envia para `api/contacto.php`, que entrega a mensagem pelo [Resend](https://resend.com) em **wilson.vicente@wilsonvicente.com** (com "Responder" para o email do visitante) e envia ao visitante uma confirmação de recepção.

A chave da API **não está no Git**: fica no servidor em `~/domains/wilsonvicente.com/private/resend.php` (fora de `public_html`):

```php
<?php return ['api_key' => 're_…', 'to' => 'wilson.vicente@wilsonvicente.com', 'domain' => 'wilsonvicente.com'];
```

Para trocar a chave basta editar esse ficheiro. Protecções: só aceita pedidos do próprio site, campo-armadilha contra robôs, validação de todos os campos e limite de 5 envios por IP em 10 minutos (20 por dia). Registo de envios (sem o conteúdo das mensagens) em `private/logs/contacto.log`.

Os WordPress dos subdomínios enviam pelo mesmo Resend através do mu-plugin `servidor/wordpress-mu-plugins/resend-mailer.php`, instalado em `wp-content/mu-plugins/` de cada um (remetente `<subdominio>@wilsonvicente.com`). A pasta `servidor/` é só referência: não é publicada.

## Páginas de serviço (SEO)

Além da página inicial há quatro páginas pensadas para pesquisas concretas no Google e em assistentes de IA:

- `criacao-de-sites/` — criação de sites em Luanda e Angola
- `lojas-virtuais/` — lojas virtuais e pagamentos em Angola
- `sistemas-web/` — sistemas à medida e plataformas de reservas (`#reservas`)
- `quanto-custa-um-site-em-angola/` — guia de preços

Usam o mesmo `css/styles.css` e `js/main.js`, com endereços absolutos (`/css/...`). Se mudar preços, prazos ou contactos, actualize também estas páginas, os dados estruturados (JSON-LD) do `index.html`, o `llms.txt` e a data `dateModified`.

O ficheiro `e8a0da0919ea62e05b2a8ae48d5deeb6.txt` é a chave do [IndexNow](https://www.indexnow.org/) (avisa o Bing e outros motores quando há páginas novas). Não o apague.

## Publicar

Envie todos os ficheiros desta pasta (excepto `.git` e `servidor/`) para a raiz do domínio, por exemplo em `public_html` na Hostinger. Configure a página de erro 404 do alojamento para usar `404.html`.

Os endereços absolutos (link canónico, Open Graph, `sitemap.xml`, `robots.txt`, `llms.txt` e dados estruturados) usam `https://wilsonvicente.com/`. Se o domínio for outro, actualize-os.

Depois de publicar, submeta `https://wilsonvicente.com/sitemap.xml` no Google Search Console.
