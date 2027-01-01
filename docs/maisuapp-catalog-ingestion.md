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
