# Integração Financeira: Contas a Pagar (Scriptcase x Omie)

Este repositório documenta a lógica de integração backend desenvolvida em **PHP puro** (dentro do ambiente Scriptcase) para automatizar o fluxo de Contas a Pagar no ERP Omie.

Diferente de outras integrações que utilizam Python para tratamento de dados, este projeto realiza todo o ciclo (Leitura, Validação, Tratamento e Envio) utilizando apenas PHP, garantindo velocidade e feedback instantâneo para o usuário final.

## 🏢 Funcionalidades Principais

O script é capaz de gerenciar uma estrutura complexa de negócios:

* **Multi-Empresa (Multi-Tenant):** O código identifica automaticamente qual filial está solicitando o pagamento (através do índice `coban`) e seleciona as credenciais de API (App Key/Secret) da empresa correspondente (Ex: Expresso, MG, SP, MS).
* **Rateio de Custos:** Lógica inteligente que distribui o valor do pagamento entre diferentes departamentos/centros de custo no Omie, baseando-se na porcentagem definida na solicitação.
* **Fluxo de Inclusão e Atualização:** O sistema primeiro registra o título e, em seguida, realiza uma atualização para garantir a amarração correta de códigos de integração e categorias fiscais.
* **Feedback Visual:** Gera uma interface HTML limpa no retorno da requisição, informando ao usuário se o sucesso foi total ou se houve erros detalhados (exibindo `faultstring` e `faultcode` do Omie).

## 🛠️ Stack Tecnológica

* **Linguagem:** PHP 7.3+ (Contexto Scriptcase)
* **Comunicação:** cURL (REST API)
* **Formato de Dados:** JSON
* **Banco de Dados:** MySQL/MariaDB (via macros Scriptcase)

## ⚙️ Lógica de Negócio

O script segue o seguinte fluxo de execução:

1.  **Identificação:** Recebe o ID da solicitação de pagamento.
2.  **Seleção de Credenciais:** Verifica em qual empresa a solicitação se origina para carregar as chaves de API corretas.
3.  **Mapeamento:**
    * Busca o `id_omie` do Fornecedor.
    * Busca a Categoria (Plano de Contas) correspondente.
    * Calcula datas de vencimento (ou define padrão +7 dias).
4.  **Envio (Etapa 1):** Envia requisição `IncluirContaPagar`.
5.  **Envio (Etapa 2):** Envia requisição `AlterarContaPagar` para forçar dados específicos de integração.
6.  **Retorno:**
    * **Sucesso:** Exibe um cartão HTML verde com detalhes e atualiza o status no banco local para "Liberado".
    * **Erro:** Exibe um cartão HTML vermelho com o motivo técnico devolvido pela API.

## ⚠️ Aviso: Ambiente Scriptcase

Este código faz uso extensivo de macros proprietárias do framework Scriptcase e variáveis globais:

* `sc_lookup()`: Para consultas ao banco.
* `sc_exec_sql()`: Para updates de status.
* `[var_global]`: Variáveis de sessão.

> **Nota:** Este código serve como documentação da regra de negócio e exemplo de implementação cURL em PHP. Ele não é executável em um ambiente PHP Standalone sem adaptações na camada de banco de dados.

## 🔒 Segurança

As credenciais de API (`app_key` e `app_secret`) foram abstraídas neste repositório por motivos de segurança. Em ambiente de produção, elas são gerenciadas através de um array de configuração seguro ou variáveis de ambiente.

---
*Desenvolvido para otimizar o setor financeiro e eliminar o lançamento manual de títulos.*