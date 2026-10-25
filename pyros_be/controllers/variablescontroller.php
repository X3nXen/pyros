<?php
require_once __DIR__ . '/../database.php';
class VariablesController
{
    public function index()
    {
        $method = $_SERVER['REQUEST_METHOD'];

        switch ($method) {
            case 'GET':
                $this->handleGet();
                break;

            case 'POST':
                $this->distinguishPost();
                break;

            default:
                http_response_code(405);
                echo json_encode(['error' => 'A kért HTTP metódus nem támogatott']);
                break;
        }
    }

    private function distinguishPost()
    {
        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true);
        if (!isset($data['method'])) {
            $this->handlePost($data);
        } else {
            $method = $data['method'];
            unset($data['method']);
            if ($method == "EDIT") {
                $this->handlePut($data);
            } else {
                $this->handlePost($data);
            }
        }
    }

    private function handleGet()
    {

    }

    private function handlePut($data)
    {
        if (!$data) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Hiányzó kötelező mezők!']);
        }
        $id = $data['id'];
        if (!$id) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Hiányzó kötelező mezők!'
            ]);
        }

        try {
            $db = Database::getConnection();

            $sql = "UPDATE variables SET json=:jsonData WHERE id=:id";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':jsonData' => json_encode($data),
                ':id' => $id
            ]);

            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Sikeres mentés!', 'id' => $id]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis elérési hiba: ' . $e->getMessage()
            ]);
        }
    }
    private function handlePost($data)
    {
        if (!$data) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Hiányzó kötelező mezők!']);
        }
        $projectId = $data['project_id'] ?? null;
        if (!$projectId) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Nincs megadott projekt'
            ]);
        }

        try {
            $db = Database::getConnection();

            $sql = "INSERT INTO variables (project_id, json) 
                    VALUES (:projectId, :jsonData)";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':projectId' => $data['project_id'],
                ':jsonData' => json_encode($data)
            ]);

            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Sikeres mentés!', 'id' => $db->lastInsertId()]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis elérési hiba: ' . $e->getMessage()
            ]);
        }
    }
}