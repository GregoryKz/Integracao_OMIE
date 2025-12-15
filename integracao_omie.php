<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Configurações por empresa
$CONFIGS = [
    "EXPRESSO" => [
        "app_key" => "x",
        "app_secret" => "x",
        "prefixo" => "PEXP"
    ],
    "MG" => [
        "app_key" => "x",
        "app_secret" => "x",
        "prefixo" => "PLOT"
    ],
    "SP" => [
        "app_key" => "x",
        "app_secret" => "x",
        "prefixo" => "PSMT"
    ],
    "MS" => [
        "app_key" => "x",
        "app_secret" => "x",
        "prefixo" => "PSET"
    ],
    "POTENCIAL TECNOLOGIA" => [
        "app_key" => "x",
        "app_secret" => "x",
        "prefixo" => "PTEC"
    ]
];

$ENDPOINT_CONTAS_PAGAR = "https://app.omie.com.br/api/v1/financas/contapagar/";
$ENDPOINT_CLIENTES = "https://app.omie.com.br/api/v1/geral/clientes/";

// Funções utilitárias
function format_cpf_cnpj($cpf_cnpj) {
    return preg_replace('/\D/', '', $cpf_cnpj);
}

function curl_request($url, $payload) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json']
    ]);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) return ['error' => true, 'message' => $err];
    $decoded = json_decode($resp, true);
    if ($decoded === null) return ['error' => true, 'message' => 'Invalid JSON response', 'raw' => $resp];
    return ['error' => false, 'response' => $decoded];
}

// Mapeamento coban
function get_company_by_regindice($reg) {
    $map = [
        11 => 'EXPRESSO',
        6  => 'MG',
        18 => 'SP',
        10 => 'MS',
        16 => 'POTENCIAL TECNOLOGIA'
    ];
    return isset($map[intval($reg)]) ? $map[intval($reg)] : 'SP';
}

// Monta nome do campo a partir do prefixo (ex: PEXP -> PEXP_id_omie)
function prefixed_column_name($prefix) {
    // prefix já vem como PEXP, PLOT, PSMT, PSET, PTEC
    return $prefix . "_id_omie";
}

// ID da solicitação
$id_sp = [id];

if (empty($id_sp)) {
    echo "<div class='error'><h2>❌ Erro Crítico</h2><p>Não foi possível identificar o ID da solicitação. Tente novamente ou contate o suporte técnico.</p></div>";
    exit;
}

// HTML inicial
echo "<html>
<head>
<meta charset='UTF-8'>
<style>
body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; background-color: #F5F6FA; color: #333; margin: 0; padding: 40px; text-align: center; }
.card { background: #fff; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); max-width: 800px; margin: auto; padding: 24px; }
h1 { color: #2F3640; font-size: 22px; margin: 0 0 12px 0; }
.success { color: #44BD32; font-weight: 700; }
.error { color: #E84118; font-weight: 700; }
.info { color: #273C75; margin-bottom: 8px; }
.details { background: #ffffff; border: 1px solid #e6e9ef; border-radius: 8px; padding: 16px; margin-top: 14px; font-size: 14px; color: #2d2d2d; box-shadow: 0 1px 4px rgba(0,0,0,0.03); }
.detail-grid { display: grid; grid-template-columns: 220px 1fr; row-gap: 10px; column-gap: 18px; align-items: start; }
.detail-label { font-weight: 700; color: #3b3b3b; }
.detail-value { color: #444; word-break: break-word; white-space: pre-wrap; }
.observacao { margin-top:10px; padding: 10px; background: #fff7e6; border: 1px solid #ffe9b8; border-radius: 6px; color: #6b4b00; font-size: 13px; }
.small { font-size: 12px; color: #666; margin-top:6px; }
</style>
</head>
<body>
<div class='card'>
<h1>Envio para Omie</h1>
<p class='info'>Processando solicitação de pagamento <b>#{$id_sp}</b>...</p>
<hr style='margin:16px 0;border:none;border-top:1px solid #eee;'>
";

// Buscar registros da SP
$sql_sp = "SELECT
              id, id_fornecedor, data_vencimento_sp, valor, codigo_barras,
              numero_nf_recibo, id_loja, id_plano_contas, envio_numerario_especificar,  id_coban
           FROM sp_solicitacao_pagamento
           WHERE id = $id_sp";

sc_lookup(ds_sp, $sql_sp);

if (empty({ds_sp})) {
    echo "<p class='error'>❌ Solicitação não encontrada no banco de dados.</p></div></body></html>";
    exit;
}

$sp = {ds_sp}[0];
$id_fornecedor       = $sp[1];
$data_vencimento     = $sp[2];
$valor               = (float)$sp[3];
$codigo_barras       = preg_replace('/\D/', '', $sp[4]);
$numero_nf           = $sp[5];
$id_loja             = $sp[6];
$id_plano_contas     = $sp[7];
$descricaoTemporaria = $sp[8];
$coban_reg_indice    = $sp[9];

// Determinar empresa via coban
$empresa_chave = get_company_by_regindice($coban_reg_indice);
$config = $CONFIGS[$empresa_chave];
$app_key = $config['app_key'];
$app_secret = $config['app_secret'];
$prefixo = $config['prefixo'];

$codigo_integracao = $prefixo . (string)$id_sp;
$emissao = date('d/m/Y');

// Buscar fornecedor (usar o campo prefixado na tabela sp_fornecedor)
$fornecedor_col = prefixed_column_name($prefixo);
$sql_for = "SELECT $fornecedor_col, cpf_cnpj FROM sp_fornecedor WHERE id = $id_fornecedor";
sc_lookup(ds_for, $sql_for);

if ({ds_for} === false) {
    echo "<p class='error'>❌ Erro ao consultar fornecedor (SQL).</p></div></body></html>";
    exit;
}

if (empty({ds_for})) {
    echo "<p class='error'>❌ Não foi possível localizar os dados do fornecedor vinculado a esta solicitação.</p></div></body></html>";
    exit;
}

$fornecedor_row = {ds_for}[0];

// pega o valor do campo prefixado (ex: PEXP_id_omie)
$id_omie_fornecedor_prefix = isset($fornecedor_row[0]) ? trim($fornecedor_row[0]) : '';
$cpf_cnpj_fornecedor = format_cpf_cnpj(trim($fornecedor_row[1]));

// se o campo prefixado não estiver preenchido, interrompe com erro (conforme solicitado)
if ($id_omie_fornecedor_prefix === "" || is_null($id_omie_fornecedor_prefix)) {
    echo "<p class='error'>❌ Fornecedor sem código Omie para o prefixo <b>{$prefixo}</b>. Verifique cadastro em <b>sp_fornecedor</b> (campo: {$fornecedor_col}).</p></div></body></html>";
    exit;
}

// usa este código direto
$codigo_omie = $id_omie_fornecedor_prefix;
$nome_fornecedor_omie = '';

// Buscar categoria (usar o campo prefixado na tabela sp_plano_contas)
$plano_col = prefixed_column_name($prefixo);
$sql_plano = "SELECT $plano_col FROM sp_plano_contas WHERE id = $id_plano_contas";
sc_lookup(ds_plano, $sql_plano);

if ({ds_plano} === false) {
    echo "<p class='error'>❌ Erro ao consultar plano de contas (SQL).</p></div></body></html>";
    exit;
}

$codigo_categoria = '';
if (!empty({ds_plano}) && isset({ds_plano}[0][0]) && trim({ds_plano}[0][0]) !== '') {
    $codigo_categoria = trim({ds_plano}[0][0]);
} else {
    // campo vazio ou não encontrado -> erro (conforme solicitado)
    echo "<p class='error'>❌ Plano de contas não possui código Omie para o prefixo <b>{$prefixo}</b>. Verifique cadastro em <b>sp_plano_contas</b> (campo: {$plano_col}).</p></div></body></html>";
    exit;
}

// Formatar datas
if (!empty($data_vencimento)) {

    $data_vencimento = trim($data_vencimento);

    $tmp = DateTime::createFromFormat('Y-m-d', $data_vencimento)
        ?: DateTime::createFromFormat('d/m/Y', $data_vencimento)
        ?: false;

    if ($tmp instanceof DateTime) {
        $vencimento = $tmp->format('d/m/Y');
    } else {
        $vencimento = date('d/m/Y', strtotime('+7 days'));
    }

} else {
    $vencimento = date('d/m/Y', strtotime('+7 days'));
}

// Rateio
$sql_rateio = "
    SELECT loja_id, percentual, valor_rateado
    FROM sp_solicitacao_pagamento_rateio
    WHERE sp_id = $id_sp
";
sc_lookup(ds_rateio, $sql_rateio);

$distribuicao = [];

if (!empty({ds_rateio})) {

    foreach ({ds_rateio} as $rateio){

        $loja_id = $rateio[0];
        $percentual = (float)$rateio[1];
        $valor_rateado = (float)$rateio[2];

        $sql_departamento = "SELECT loj_id_omie FROM tb_coban_loja WHERE loj_indice = $loja_id";
        sc_lookup(ds_dep, $sql_departamento);

        $departamento_omie = !empty({ds_dep}[0][0]) ? {ds_dep}[0][0] : "Financeiro";

        $distribuicao[]= [
            "cCodDep" => $departamento_omie,
            "nValDep" => $valor_rateado,
            "nPerDep" => $percentual
        ];
    }

} else {

    $sql_departamento = "SELECT loj_id_omie FROM tb_coban_loja WHERE loj_indice = $id_loja";
    sc_lookup(ds_dep, $sql_departamento);

    $departamento_omie = !empty({ds_dep}[0][0]) ? {ds_dep}[0][0] : "Financeiro";

    $distribuicao[] = [
        "cCodDep" => $departamento_omie,
        "nValDep" => floatval($valor),
        "nPerDep" => 100
    ];
}

// Incluir Conta Pagar
$payload_incluir = [
    "call" => "IncluirContaPagar",
    "app_key" => $app_key,
    "app_secret" => $app_secret,
    "param" => [[
        "codigo_lancamento_integracao" => "001",
        "codigo_cliente_fornecedor"    => $codigo_omie,
        "valor_documento"              => $valor,
        "data_emissao"                 => $emissao,
        "data_vencimento"              => $vencimento,
        "data_previsao"                => $vencimento,
        "observacao"                   => $descricaoTemporaria,
        "numero_documento_fiscal"      => $numero_nf,
        "codigo_categoria"             => $codigo_categoria,
        "distribuicao"                 => $distribuicao
    ]]
];

$res_incluir = curl_request($ENDPOINT_CONTAS_PAGAR, $payload_incluir);

if ($res_incluir['error']) {
    $erro = htmlspecialchars($res_incluir['message']);
    echo "<p class='error'>❌ Erro ao conectar com Omie: {$erro}</p></div></body></html>";
    exit;
}

$ret_incluir = $res_incluir['response'];

$codigo_lanc_omie = $ret_incluir['codigo_lancamento_omie'] ?? '';

if (empty($codigo_lanc_omie)) {

    $erro_detalhe = '';

    if(isset($ret_incluir['faultstring']))
        $erro_detalhe .= "<b>Mensagem do Omie:</b> " . htmlspecialchars($ret_incluir['faultstring']) . "<br>";

    if(isset($ret_incluir['faultcode']))
        $erro_detalhe .= "<b>Código do erro:</b> " . htmlspecialchars($ret_incluir['faultcode']) . "<br>";

    echo "<p class='error'>❌ Não foi possível registrar o lançamento no Omie.</p>";
    echo $erro_detalhe ?
        "<div class='details'>{$erro_detalhe}</div>" :
        "<div class='details'>Nenhuma mensagem detalhada foi retornada pela API.</div>";

    exit;
}

// Atualizar Conta Pagar
$payload_atualizar = [
    "call" => "AlterarContaPagar",
    "app_key" => $app_key,
    "app_secret" => $app_secret,
    "param" => [[
        "codigo_lancamento_omie"           => $codigo_lanc_omie,
        "codigo_lancamento_integracao"     => $codigo_integracao,
        "codigo_cliente_fornecedor"        => $codigo_omie,
        "valor_documento"                  => $valor,
        "data_vencimento"                  => $vencimento,
        "data_previsao"                    => $vencimento,
        "observacao"                       => $descricaoTemporaria,
        "numero_documento_fiscal"          => $numero_nf,
        "numero_documento"                 => $id_sp,
        "numero_pedido"                    => $id_sp,
        "codigo_tipo_documento"            => "NFAV",
        "codigo_barras_ficha_compensacao"  => $codigo_barras,
        "codigo_categoria"                 => $codigo_categoria
    ]]
];

$res_atualizar = curl_request($ENDPOINT_CONTAS_PAGAR, $payload_atualizar);

if ($res_atualizar['error']) {
    $erro = htmlspecialchars($res_atualizar['message']);
    echo "<p class='error'>❌ Erro ao atualizar no Omie: {$erro}</p></div></body></html>";
    exit;
}

$ret_atualizar = $res_atualizar['response'];

if (isset($ret_atualizar['faultstring'])) {

    $motivo = htmlspecialchars($ret_atualizar['faultstring']);
    $codigo = isset($ret_atualizar['faultcode']) ? htmlspecialchars($ret_atualizar['faultcode']) : '---';

    echo "<div class='error'>
        <h2>❌ Envio para o OMIE não realizado!</h2>
        <p><b>Motivo técnico:</b> {$motivo}</p>
        <p><b>Código do erro:</b> {$codigo}</p>
        <div class='details'><b>Recomendações:</b><br>
        • Verifique se o código de integração <b>{$codigo_integracao}</b> já foi usado.<br>
        • Confira se os dados (fornecedor, valor, vencimento) estão válidos.<br>
        • Caso o erro persista, contate o suporte técnico.</div>
    </div></body></html>";

    exit;
}

// Dados para exibição
$sql_nome_cat = "SELECT descricao FROM sp_plano_contas WHERE id_omie = '$codigo_categoria'";
sc_lookup(ds_nome_cat, $sql_nome_cat);

$nome_categoria = (isset({ds_nome_cat}[0][0]) && !empty({ds_nome_cat}[0][0]))
    ? {ds_nome_cat}[0][0]
    : 'Outros (não vinculado)';

$sql_nome_for = "SELECT nome_fantasia FROM sp_fornecedor WHERE cpf_cnpj = '$cpf_cnpj_fornecedor'";
sc_lookup(ds_nome_for, $sql_nome_for);

$nome_fornecedor_local = (isset({ds_nome_for}[0][0]) && !empty({ds_nome_for}[0][0]))
    ? {ds_nome_for}[0][0]
    : '';

$nome_fornecedor = !empty($nome_fornecedor_local)
    ? $nome_fornecedor_local
    : ($nome_fornecedor_omie ?: 'Fornecedor não encontrado');

$msg_categoria = "";
if (empty($codigo_categoria) || $codigo_categoria == "2.40.99") {
    $msg_categoria =
        "<div class='observacao'><b>⚠️ Observação:</b> Plano de contas não vinculado no Omie. Enviando como categoria padrão <b>2.40.99 - Outros</b>.</div>";
}

$cpf_formatado = $cpf_cnpj_fornecedor;

if (strlen($cpf_cnpj_fornecedor) == 11) {
    $cpf_formatado =
        substr($cpf_cnpj_fornecedor, 0, 3) . ".***.***-" . substr($cpf_cnpj_fornecedor, -2);
} elseif (strlen($cpf_cnpj_fornecedor) == 14) {
    $cpf_formatado =
        substr($cpf_cnpj_fornecedor, 0, 2) . ".***.***/****-" . substr($cpf_cnpj_fornecedor, -2);
}

$codigo_integracao_exib = htmlspecialchars($codigo_integracao);

// Exibir sucesso
echo "<div class='success'>
        <h2>✅ Solicitação enviada com sucesso!</h2>
        <p>O registro foi processado e sincronizado com o Omie.</p>
        <p><b>Código de integração:</b> {$codigo_integracao_exib}</p>

        <div class='details'>
            <div class='detail-grid'>
                <div class='detail-label'>Código Omie:</div><div class='detail-value'>{$codigo_lanc_omie}</div>

                <div class='detail-label'>Fornecedor:</div><div class='detail-value'>{$nome_fornecedor} ({$cpf_formatado})</div>

                <div class='detail-label'>Valor:</div><div class='detail-value'>R$ " . number_format($valor,2,',','.') . "</div>

                <div class='detail-label'>Descrição:</div><div class='detail-value'>{$descricaoTemporaria}</div>

                <div class='detail-label'>Número NF/Recibo:</div><div class='detail-value'>{$numero_nf}</div>

                <div class='detail-label'>Vencimento:</div><div class='detail-value'>{$vencimento}</div>

                <div class='detail-label'>Categoria (Plano de Contas):</div>
                <div class='detail-value'>{$nome_categoria} ({$codigo_categoria}) {$msg_categoria}</div>

                <div class='detail-label'>Código de Barras:</div><div class='detail-value'>{$codigo_barras}</div>
            </div>

            <div class='small'>Obs: se alguma informação estiver diferente do esperado, verifique o cadastro no Omie.</div>
        </div>
    </div>
    </body></html>";

// Atualizar status na SP
$sql_update = "
    UPDATE sp_solicitacao_pagamento
    SET usuario_autorizacao4 = '$usr_login',
        status = 'L',
        autorizacao4 = 'S'
    WHERE id = $id_sp
";
sc_exec_sql($sql_update);
