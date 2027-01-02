# MaisuApp — Modelo A: Catálogo regional Chūgoku

## Escopo
- Público: japonês e estrangeiro.
- Território inicial: Tottori (31), Shimane (32), Okayama (33), Hiroshima (34), Yamaguchi (35).
- Modelo: catálogo de descoberta e geração de contatos; não é ainda um marketplace transacional.

## Fonte
gBizINFO (METI), REST API v2. A API retorna informações básicas de empresas, incluindo número corporativo, nome e endereço. A presença no cadastro corporativo não comprova, por si só, que a empresa presta serviços ao consumidor.

Fonte oficial: https://content.info.gbiz.go.jp/api/index.html
Swagger v2: https://api.info.gbiz.go.jp/hojin/swagger-ui/index.html
Termos: https://help.info.gbiz.go.jp/hc/ja/articles/4999421139102-API-%E3%83%87%E3%83%BC%E3%82%BF%E3%83%80%E3%82%A6%E3%83%B3%E3%83%AD%E3%83%BC%E3%83%89%E5%88%A9%E7%94%A8%E8%A6%8F%E7%B4%84

## Credencial
O token é lido de `GBIZINFO_API_TOKEN` no ambiente do sistema e mapeado em `config/services.php` como `services.gbizinfo.api_token`. Não armazenar o token no repositório, em arquivos versionados, logs ou prompts. A credencial atualmente está configurada no ambiente de usuário do MSI.

## Sincronização via API v2
Cada execução do comando faz exatamente uma chamada GET à API v2, para uma única província/página, com o cabeçalho `X-hojinInfo-api-token`. A documentação indica páginas 1-10 e até 5.000 resultados por página. Começar com um dry-run e limite baixo:

```bash
php artisan maisu:sync-gbizinfo 32 --page=1 --limit=5 --dry-run
php artisan maisu:sync-gbizinfo 32 --page=1 --limit=5
```

A sincronização não agenda nem percorre automaticamente todas as páginas. Cada chamada deve ser controlada para respeitar a frequência declarada ao gBizINFO. Os registros importados permanecem `candidate / pending_verification` e não são publicados automaticamente.

## Importação CSV alternativa
Primeiro validar sem gravar:

```bash
php artisan maisu:import-gbizinfo storage/app/imports/gbizinfo.csv --dry-run
```

Importar candidatos:

```bash
php artisan maisu:import-gbizinfo storage/app/imports/gbizinfo.csv
```

A importação lê somente número corporativo, nome empresarial e endereço. Não importa telefone, e-mail, avaliações, fotos, textos de terceiros ou dados de pessoas de contato. Apenas registros localizados nas cinco províncias são aceitos.

## Publicação
Um registro permanece candidate / pending_verification. Após revisão humana da pertinência do serviço e dos direitos de publicação:

```bash
php artisan maisu:publish-candidate ID CATEGORIA --confirm-relevance --confirm-source-rights
```

O endpoint público GET /api/catalog retorna somente registros active, published e aprovados, com categoria e rótulos explícitos de perfil reivindicado/não reivindicado e verificação.

## Piloto de conectividade — 2027-01-01
A API respondeu HTTP 200 para uma consulta de teste na província de Shimane (código 32). Foram recebidos cinco registros e guardados localmente em `storage/app/imports/gbizinfo-shimane-pilot.csv`, contendo apenas número corporativo, nome e endereço. Nenhum registro foi gravado no banco de dados.

## Pendências técnicas
PHP e Composer ainda não estão disponíveis no PATH do MSI. Portanto, a sintaxe PHP, os comandos Artisan, as migrations e os testes Laravel ainda não foram executados. A sincronização agendada e a captura completa das cinco províncias também não estão habilitadas.

## Validação local no MSI — 2027-01-01
- PHP 8.1.34 instalado para compatibilidade com o Dockerfile legado; Composer 2.10.3 disponível via wrapper local. Extensões usadas: cURL, OpenSSL, mbstring, PDO MySQL, PDO SQLite e sodium.
- A migration `2027_01_01_000001_add_gbizinfo_catalog_provenance` foi aplicada com sucesso em um SQLite isolado de staging; todas as sete colunas esperadas foram verificadas.
- API gBizINFO: consulta de Shimane com limite 5 respondeu HTTP 200; dry-run: 5 válidos, 0 ignorados, 0 erros, sem gravações.
- Captura adicional: 100 registros de Shimane exportados em UTF-8; dry-run CSV: 100 válidos, 0 ignorados, 0 erros.
- Importação em SQLite isolado de staging: 100 candidatos criados e 100 eventos de auditoria. Todos permanecem `candidate / pending_verification`; nenhum perfil foi publicado. O banco de produção não foi acessado.
- PHPUnit: 8 testes aprovados, 40 assertions. Node: `npm run check` e `npm test` aprovados (1 teste).
- Preview local do Node MVP responde HTTP 200 em `http://127.0.0.1:3901`; API health retorna `ok`. O preview fica restrito ao loopback do MSI.

## Bloqueio de deploy / produção
O repositório ainda está no legado Laravel 8.79 / PHP 8.1.34. PHP 8.1 chegou ao fim de vida em 31/12/2025; não recebe mais correções oficiais de segurança. Fonte: https://www.php.net/eol.php

Além disso, `composer audit --locked` identificou 167 advisories em 23 pacotes, incluindo alertas críticos/altos. O deploy público e a migration em produção ficam bloqueados até atualizar a stack e remediar os advisories. Não desativar o bloqueio de segurança do Composer para forçar a publicação.

O contexto executivo do projeto também registra a Trilha B (Next.js 14 + Supabase Tóquio) como direção recomendada e o legado Laravel como candidato a arquivamento após backup. Portanto, a publicação do Laravel atual não deve ser tratada como deploy final do MaisuApp 2.0 sem uma decisão arquitetural explícita.
