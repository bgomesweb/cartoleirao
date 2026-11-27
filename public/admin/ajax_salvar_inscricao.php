<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Config/bootstrap.php';

use Cartoleirao\Auth\AdminAuth;
use Cartoleirao\Helpers\Csrf;
use Cartoleirao\Models\League;
use Cartoleirao\Models\Registrant;

header('Content-Type: application/json');
AdminAuth::requireLoginAjax();

$fail = static function (string $msg, int $code = 400): never {
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
};

if (!Csrf::isValid($_POST['_csrf'] ?? null)) {
    $fail('Requisição inválida');
}

$id = (int) ($_POST['id'] ?? 0);
$data = [
    'league_id' => (int) ($_POST['league_id'] ?? 0),
    'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150),
    'email' => mb_strtolower(mb_substr(trim((string) ($_POST['email'] ?? '')), 0, 150)),
    'whatsapp' => mb_substr(trim((string) ($_POST['whatsapp'] ?? '')), 0, 20),
    'cartola_team_name' => mb_substr(trim((string) ($_POST['cartola_team_name'] ?? '')), 0, 150),
];

if ($data['name'] === '' || $data['whatsapp'] === '' || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
    $fail('Informe nome, e-mail válido e WhatsApp.');
}

try {
    if ($id > 0) {
        if (!Registrant::findById($id)) {
            $fail('Inscrição não encontrada.', 404);
        }
        Registrant::updateData($id, $data);
    } else {
        if ($data['league_id'] <= 0) {
            $fail('Liga inválida.');
        }
        Registrant::create($data);
    }
} catch (InvalidArgumentException $e) {
    $fail($e->getMessage());
}

echo json_encode(['ok' => true]);
