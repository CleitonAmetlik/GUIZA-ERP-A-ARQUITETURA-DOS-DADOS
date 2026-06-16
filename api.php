<?php
// Configurações de Cabeçalho e CORS (Essencial para o JS Fetch funcionar)
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

// Responde a requisições Preflight (OPTIONS) do navegador
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Credenciais do Banco de Dados
$host = "localhost"; 
$db_name = "locadora_erp_master"; 
$username = "root"; 
$password = ""; 

// Conexão via PDO com configuração rigorosa de erros
try {
    $conn = new PDO("mysql:host=$host;dbname=$db_name;charset=utf8", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) { 
    die(json_encode(["success" => false, "error" => "Conexão SGBD falhou: " . $e->getMessage()])); 
}

$action = $_GET['action'] ?? '';

// Lista das 17 tabelas físicas permitidas (Whitelist contra SQL Injection)
$tabelas_permitidas = [
    'categorias_tarifas', 'marcas', 'modelos', 'itens_opcionais',
    'clientes', 'enderecos_clientes', 'condutores',
    'veiculos', 'manutencoes', 'multas_transito',
    'reservas', 'locacoes', 'locacoes_opcionais', 'vistorias',
    'centros_custo', 'contas_contabeis', 'lancamentos_financeiros'
];

// Mapeamento das chaves primárias de cada tabela para a exclusão
$chaves_primarias = [
    'categorias_tarifas' => 'id_categoria',
    'marcas' => 'id_marca',
    'modelos' => 'id_modelo',
    'itens_opcionais' => 'id_opcional',
    'clientes' => 'id_cliente',
    'enderecos_clientes' => 'id_endereco', 
    'condutores' => 'id_condutor',
    'veiculos' => 'id_veiculo',
    'manutencoes' => 'id_manutencao',
    'multas_transito' => 'id_multa',
    'reservas' => 'id_reserva',
    'locacoes' => 'id_locacao',
    'locacoes_opcionais' => 'id_relacao',
    'vistorias' => 'id_vistoria',
    'centros_custo' => 'id_centro_custo',
    'contas_contabeis' => 'id_conta_contabil',
    'lancamentos_financeiros' => 'id_lancamento'
];

// ============================================================================
// ROTA GET: ALIMENTAÇÃO DA INTERFACE (BUSCA TODAS AS 17 TABELAS)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'buscar_dashboard') {
    $res = [];
    
    try {
        // Varre o array de tabelas e faz um SELECT de cada uma delas
        foreach ($tabelas_permitidas as $tabela) {
            try {
                $stmt = $conn->query("SELECT * FROM `$tabela`");
                $res[$tabela] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                // Se a tabela ainda não existir no MySQL, devolve array vazio para não quebrar o front
                $res[$tabela] = [];
            }
        }
        echo json_encode($res);
    } catch(Exception $e) {
        echo json_encode(["success" => false, "error" => $e->getMessage()]);
    }
    exit;
}

// ============================================================================
// ROTA POST: INSERIR GENÉRICO (CREATE)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'inserir') {
    $tabela = $_GET['tabela'] ?? '';
    
    // Valida se a tabela está na lista permitida
    if (!in_array($tabela, $tabelas_permitidas)) {
        echo json_encode(["success" => false, "error" => "Tabela não permitida no modelo."]);
        exit;
    }

    // Lê os dados do corpo da requisição (JSON vindo do fetch)
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (empty($data)) {
        echo json_encode(["success" => false, "error" => "Nenhum dado enviado."]);
        exit;
    }

    // Prepara as colunas e os placeholders (?, ?, ?) dinamicamente
    $colunas = array_keys($data);
    $valores = array_values($data);
    
    $placeholders = implode(', ', array_fill(0, count($colunas), '?'));
    $colunasStr = implode('`, `', $colunas);

    try {
        $sql = "INSERT INTO `$tabela` (`$colunasStr`) VALUES ($placeholders)";
        $stmt = $conn->prepare($sql);
        $stmt->execute($valores);
        
        echo json_encode(["success" => true, "message" => "Registro inserido com sucesso"]);
    } catch(Exception $e) {
        echo json_encode(["success" => false, "error" => "Erro SQL: " . $e->getMessage()]);
    }
    exit;
}

// ============================================================================
// ROTA POST: DELETAR GENÉRICO (DELETE)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'deletar') {
    $tabela = $_GET['tabela'] ?? '';
    $id = $_GET['id'] ?? '';

    // Validações de segurança
    if (!in_array($tabela, $tabelas_permitidas)) {
        echo json_encode(["success" => false, "error" => "Tabela não permitida."]);
        exit;
    }
    if (empty($id)) {
        echo json_encode(["success" => false, "error" => "ID do registro não informado."]);
        exit;
    }

    // Descobre qual é o nome da coluna de Chave Primária da tabela solicitada
    $pk = $chaves_primarias[$tabela] ?? 'id';

    try {
        $sql = "DELETE FROM `$tabela` WHERE `$pk` = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$id]);
        
        echo json_encode(["success" => true, "message" => "Registro deletado com sucesso"]);
    } catch(Exception $e) {
        echo json_encode(["success" => false, "error" => "Erro de Integridade (A tabela pode possuir dados vinculados): " . $e->getMessage()]);
    }
    exit;
}

// Retorno padrão caso rota não seja encontrada
echo json_encode(["error" => "Endpoint ou Método Inválido"]);
?>