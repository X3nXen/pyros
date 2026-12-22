<?php
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../services/AuditService.php';

class VehicleController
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
            $this->handleGetVehicle($_GET['id']);
        } else {
            $this->handleGet();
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

    private function handleGetVehicle($id)
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT * FROM vehicles WHERE id=:id");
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
            $db = Database::getConnection();
            if (!isset($_GET['project_id']) || empty($_GET['project_id'])) {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Nincs megadva projekt!']);
            }
            $projectId = $_GET['project_id'];
            $sql = "SELECT id, name FROM vehicles WHERE project_id=:projectId";
            $stmt = $db->prepare($sql);

            $stmt->execute([
                ':projectId' => $projectId
            ]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            http_response_code(200);
            echo json_encode($data);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis lekérdezési hiba: ' . $e->getMessage()
            ]);
        }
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
                'message' => 'Nincs megadott projekt'
            ]);
        }

        try {
            $db = Database::getConnection();
            $db->beginTransaction();

            $stmt = $db->prepare("UPDATE standings SET consumption=null WHERE measurement_type='VIRTUAL' AND id=(SELECT standing_id FROM vehicles WHERE id=:id)");
            $stmt->execute([':id' => $id]);
            $sql = "UPDATE vehicles SET 
                        name=:name, 
                        complex_id=:complexId, 
                        standing_id=:standingId, 
                        usage_metric=:usageMetric, 
                        usage_value=:usageValue, 
                        usage_value2=:usageValue2,
                        fuel=:fuel,
                        hibrid=:hibrid,
                        motor_size=:motorSize,
                        capacity=:capacity,
                        vehicle_category=:vehicleCategory,
                        chargeable=:chargeable
                    WHERE id=:id";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':name' => $data['name'],
                ':complexId' => $data['complex'],
                ':standingId' => $data['subStanding'],
                ':usageMetric' => $data['usageMetric'],
                ':usageValue' => $data['usageValue'],
                ':usageValue2' => $data['usageValue2'],
                ':fuel' => $data['fuel'],
                ':hibrid' => !empty($data['hibrid']) ? 1 : 0,
                ':motorSize' => $data['motorSize'],
                ':capacity' => $data['capacity'] ?? 0,
                ':vehicleCategory' => $data['category'],
                ':chargeable' => (int) $data['chargeable'],
                ':id' => $id
            ]);


            $stmt = $db->prepare("SELECT measurement_type FROM standings WHERE id=:standingId");
            $stmt->execute([':standingId' => $data['subStanding']]);
            $standingData = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($standingData && $standingData['measurement_type'] == 'VIRTUAL') {
                $sql = "UPDATE standings SET consumption=:consumption_json WHERE id=:standingId AND measurement_type='VIRTUAL'";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    ':standingId' => $data['subStanding'],
                    ':consumption_json' => json_encode(AuditService::calculateVehicleTotal($data))
                ]);
            }


            $db->commit();

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Jármű sikeresen elmentve',
                'id' => $id
            ]);
        } catch (PDOException $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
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
            $db->beginTransaction();
            $sql = 'INSERT INTO vehicles(name, project_id, complex_id, standing_id, usage_metric, usage_value, usage_value2, fuel, hibrid, motor_size, capacity, vehicle_category, chargeable)
                    VALUES (:name, :projectId, :complexId, :standingId, :usageMetric, :usageValue, :usageValue2, :fuel, :hibrid, :motorSize, :capacity, :vehicleCategory, :chargeable)';
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':name' => $data['name'],
                ':projectId' => $projectId,
                ':complexId' => $data['complex'],
                ':standingId' => $data['subStanding'],
                ':usageMetric' => $data['usageMetric'],
                ':usageValue' => $data['usageValue'],
                ':usageValue2' => $data['usageValue2'],
                ':fuel' => $data['fuel'],
                ':hibrid' => !empty($data['hibrid']) ? 1 : 0,
                ':motorSize' => $data['motorSize'],
                ':capacity' => $data['capacity'] ?? 0,
                ':vehicleCategory' => $data['category'],
                ':chargeable' => (int) $data['chargeable']
            ]);

            $insertedId = $db->lastInsertId();

            $sql = 'INSERT INTO standings_to_other (standing, reference, type)  VALUES(:standing, :reference, :type)';
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':standing' => $data['subStanding'],
                ':reference' => $insertedId,
                ':type' => 'VEHICLE'
            ]);

            $stmt = $db->prepare("SELECT measurement_type FROM standings WHERE id=:standingId");
            $stmt->execute([':standingId' => $data['subStanding']]);
            $standingData = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($standingData && $standingData['measurement_type'] == 'VIRTUAL') {
                $sql = "UPDATE standings SET consumption=:consumption_json WHERE id=:standingId AND measurement_type='VIRTUAL'";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    ':standingId' => $data['subStanding'],
                    ':consumption_json' => json_encode(AuditService::calculateVehicleTotal($data))
                ]);
            }


            $db->commit();

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Jármű sikeresen elmentve',
                'id' => $insertedId
            ]);
        } catch (PDOException $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis elérési hiba: ' . $e->getMessage()
            ]);
        }
    }
}