<?php
require_once __DIR__ . '/../database.php';

class ComplexController
{

    public function index()
    {
        $method = $_SERVER['REQUEST_METHOD'];

        switch ($method) {
            case 'GET':
                $this->distinguishGet();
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

    private function distinguishGet()
    {
        if (isset($_GET['id'])) {
            $this->handleGetComplex($_GET['id']);
        } else {
            $this->handleGet();
        }
    }

    private function handleGetComplex($id)
    {
        try {
            $db = Database::getConnection();
            $sql = "SELECT * FROM complex WHERE id=:id";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':id' => $id
            ]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            http_response_code(200);
            echo json_encode($data[0]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis lekérdezési hiba: ' . $e->getMessage()
            ]);
        }
    }
    private function handleGet()
    {
        try {
            if (!isset($_GET['project_id']) || empty($_GET['project_id'])) {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Nincs megadva projekt!']);
            }
            $projectId = $_GET['project_id'];
            $db = Database::getConnection();


            $sql = "SELECT id, name FROM complex WHERE project_id=:projectId";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':projectId' => $projectId
            ]);

            $standings = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($standings as &$item) {
                $item['id'] = (string) $item['id'];
            }

            http_response_code(200);
            echo json_encode($standings);

        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis lekérdezési hiba: ' . $e->getMessage()
            ]);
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

    private function handlePut($data)
    {
        $id = $data['id'] ?? null;
        $name = $data['name'] ?? null;
        $address = $data['address'] ?? null;
        $postal = $data['postal'] ?? null;
        $city = $data['city'] ?? null;
        $parcelNumber = $data['parcelNumber'] ?? null;
        $projectId = $data['project_id'] ?? null;
        $podId = $data['podId'] ?? null;

        $standingIds = $data['meterStandings'] ?? [];

        if (!$id || !$projectId || !$name || !$address || !$postal || !$city || !$parcelNumber || count($standingIds) === 0) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => 'Hiányzó kötelező mezők!']);
            return;
        }

        $db = null;

        try {
            $db = Database::getConnection();

            $sql = "UPDATE complex SET name=:name, address=:address, postal=:postal, city=:city, parcelNumber=:parcelNumber, complex_json=:complexJson WHERE id=:id";

            $stmt = $db->prepare($sql);

            $stmt->execute([
                ':name' => $name,
                ':address' => $address,
                ':postal' => $postal,
                ':city' => $city,
                ':parcelNumber' => $parcelNumber,
                ':complexJson' => json_encode($data),
                ':id' => $id
            ]);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Telephely sikeresen elmentve!',
                'id' => $id
            ]);

        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis hiba: ' . $e->getMessage()
            ]);
        }
    }
    private function handlePost($data)
    {
        $name = $data['name'] ?? null;
        $address = $data['address'] ?? null;
        $postal = $data['postal'] ?? null;
        $city = $data['city'] ?? null;
        $parcelNumber = $data['parcelNumber'] ?? null;
        $projectId = $data['project_id'] ?? null;
        $podId = $data['podId'] ?? null;

        $standingIds = $data['meterStandings'] ?? [];

        if (!$projectId || !$name || !$address || !$postal || !$city || !$parcelNumber || count($standingIds) === 0) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => 'Hiányzó kötelező mezők!']);
            return;
        }

        $db = null;

        try {
            $db = Database::getConnection();

            $sql = "INSERT INTO complex 
                        (name, address, postal, city, parcelNumber, project_id, complex_json) 
                    VALUES 
                        (:name, :address, :postal, :city, :parcelNumber, :project_id, :complexJson)";

            $stmt = $db->prepare($sql);

            $stmt->execute([
                ':name' => $name,
                ':address' => $address,
                ':postal' => $postal,
                ':city' => $city,
                ':parcelNumber' => $parcelNumber,
                ':project_id' => $projectId,
                ':complexJson' => json_encode($data),
            ]);

            $insertedId = $db->lastInsertId();

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Telephely sikeresen elmentve!',
                'id' => $insertedId
            ]);

        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis hiba: ' . $e->getMessage()
            ]);
        }
    }
}