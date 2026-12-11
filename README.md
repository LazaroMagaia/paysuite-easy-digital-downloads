# PaySuite for Easy Digital Downloads

Plugin de WordPress que permite aceitar pagamentos no [Easy Digital Downloads](https://easydigitaldownloads.com/) (EDD) através do [PaySuite](https://paysuite.tech) (M-Pesa, e-Mola, Mkesh, cartão e pagamento por referência).

O cliente é redirecionado para o checkout do PaySuite, paga, e o PaySuite avisa o site por webhook para a compra passar a **Complete**.

## Requisitos

- WordPress 6.0 ou superior
- PHP 7.4 ou superior
- Easy Digital Downloads instalado e ativo
- Conta PaySuite com token de API e segredo de webhook
- Permalinks do WordPress diferentes de "Plain" (por exemplo "Post name")

## Instalação

1. Copie a pasta `paysuite-edd` para `wp-content/plugins/`.
2. Ative **PaySuite for Easy Digital Downloads** em *Plugins*.

## Configuração

1. **Moeda.** O EDD não traz o Metical, por isso o plugin acrescenta-o. Vá a *Downloads → Settings → General → Currency Settings*, escolha **Metical moçambicano (MZN)** e grave. Aí também escolhe a posição do símbolo e os separadores de milhares e decimais.
2. **Credenciais.** Abra *Downloads → Settings → Payments → PaySuite* e preencha:
   - **Token da API**: token da sua conta PaySuite.
   - **Segredo do webhook**: usado para validar a assinatura `X-Signature`.
3. **Ativar o gateway.** Em *Downloads → Settings → Payments → General*, marque **PaySuite** em *Active Gateways* e grave.

O PaySuite só aparece no checkout quando a moeda da loja é **MZN**.

## Como funciona

1. O cliente escolhe o PaySuite no checkout e finaliza a compra.
2. O plugin cria a compra no EDD com o estado **Pending**.
3. O plugin procura o contacto do cliente no PaySuite pelo email. Se existir, usa o `contact_id`; se não existir, cria o contacto e usa o id novo. Se isto falhar, o pagamento segue sem contacto e o checkout do PaySuite pede os dados ao cliente.
4. O plugin cria o pagamento (`POST /payments`) e redireciona o cliente para o `checkout_url`.
5. Depois de pagar, o cliente volta ao site e é levado à página de confirmação da compra do EDD.
6. O PaySuite chama o webhook e a compra passa a **Complete** (ou **Failed**).

### Referência do pagamento

A referência enviada ao PaySuite tem o formato `EDD<id da compra>X<8 caracteres aleatórios>`, por exemplo `EDD12XaB3dE9fG`. É guardada na compra (`_paysuite_reference`).

O PaySuite exige referências **únicas na conta inteira** e só aceita caracteres alfanuméricos. O sufixo aleatório evita colisões quando vários sites ou ambientes de teste partilham o mesmo token (o erro seria *"The Reference has already been taken"*).

### Webhook

Endereço:

```
https://O-SEU-SITE/wp-json/paysuite-edd/v1/webhook
```

- Método `POST`, com o cabeçalho `X-Signature` (HMAC-SHA256 do corpo bruto com o segredo do webhook).
- Eventos tratados: `payment.success` (compra concluída) e `payment.failed` (compra falhada).
- A referência recebida tem de ser a guardada na compra, e se o webhook trouxer o valor, tem de coincidir com o total.
- É idempotente: repetir o mesmo webhook não duplica nada, e uma compra já concluída nunca passa a falhada.
- O endereço é enviado ao PaySuite em cada pagamento (`callback_url`), por isso não precisa de o configurar no painel.

### Regresso do checkout

O PaySuite recebe um `return_url` curto e sem parâmetros (`/wp-json/paysuite-edd/v1/return/<token>`), que depois redireciona para a página de confirmação do EDD. O token é assinado, por isso não permite abrir a confirmação de outra compra.

> A API do PaySuite devolve erro 500 com URLs de retorno longos (com `?` e vários `&`). Por isso o plugin não envia o URL de confirmação do EDD diretamente.

## Estrutura

```
paysuite-edd/
├── paysuite-edd.php                      Ficheiro principal
└── includes/
    ├── class-paysuite-edd-currency.php   Moeda MZN
    ├── class-paysuite-edd-settings.php   Definições (token e segredo do webhook)
    ├── class-paysuite-edd-client.php     Cliente da API (pagamentos e contactos)
    ├── class-paysuite-edd-gateway.php    Gateway do EDD (processamento do pagamento)
    └── class-paysuite-edd-webhook.php    Webhook e rota de regresso
```

## Desenvolvimento local

Ambiente Docker com WordPress, MariaDB, WP-CLI e Mailpit:

| Serviço | Endereço |
| --- | --- |
| Site | http://localhost:8063 |
| Admin | http://localhost:8063/wp-admin (`admin` / `admin`) |
| Emails (Mailpit) | http://localhost:8027 |

```bash
docker compose up -d
docker compose --profile tools run --rm wpcli wp plugin list
```

O PaySuite não consegue chamar `localhost`. Para testar o webhook localmente:

1. Exponha o site com um túnel (por exemplo `ngrok http 8063`).
2. Defina o URL público em `WORDPRESS_CONFIG_EXTRA` no `docker-compose.yml`:

```php
define('PAYSUITE_EDD_PUBLIC_URL', 'https://xxxx.ngrok-free.app');
```

Só o `callback_url` usa este valor. **Não o defina em produção.**

Para simular um webhook, use a referência que aparece na nota da compra (*Downloads → Payment History*):

```bash
BODY='{"event":"payment.success","data":{"id":"teste123","reference":"EDD12XaB3dE9fG"}}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "SEGREDO" | awk '{print $2}')

curl -i -X POST "http://localhost:8063/?rest_route=/paysuite-edd/v1/webhook" \
  -H "Content-Type: application/json" \
  -H "X-Signature: $SIG" \
  -d "$BODY"
```

Respostas: `200` (processado), `401` (assinatura inválida).

## Resolução de problemas

| Sintoma | Causa provável |
| --- | --- |
| O PaySuite não aparece em *Active Gateways* | O plugin está inativo ou o ficheiro principal não carrega todos os ficheiros de `includes/` |
| O PaySuite não aparece no checkout | A moeda da loja não é MZN, ou o gateway não está marcado como ativo |
| "The Reference has already been taken" | Usa uma versão antiga do plugin, com referência sem sufixo aleatório |
| "O PaySuite recusou o pedido de pagamento" | Veja o motivo no `debug.log` (linha `PaySuite pagamento falhou`) |
| Erro 500 do PaySuite ao criar o pagamento | URL de retorno com `?rest_route=`: ponha os permalinks em "Post name" |
| Webhook devolve `401` | Segredo do webhook diferente do configurado no PaySuite |
| 404 ao voltar do checkout | Vá a *Settings → Permalinks* e grave para renovar as rotas |
| Compra fica em Pending | O PaySuite não conseguiu chamar o webhook (URL público, HTTPS e segredo) |

Para depurar, ative `WP_DEBUG` e `WP_DEBUG_LOG` no `wp-config.php` e procure `PaySuite` em `wp-content/debug.log`. Com `WP_DEBUG` ligado, o checkout mostra o motivo técnico do erro ao cliente. Depois de depurar, ponha `WP_DEBUG` a `false` e apague o `debug.log`.

## Limitações

- Só aceita compras em **MZN**.
- Reembolsos ainda não são suportados (faça-os no painel do PaySuite e atualize a compra manualmente).
- O checkout do EDD não tem campo de telefone, por isso o contacto é criado só com nome e email.
- O carrinho é esvaziado quando o cliente é enviado ao PaySuite. Se desistir lá, tem de voltar a adicionar o produto.

## Licença

GPL-2.0-or-later.# paysuite-easy-digital-downloads
