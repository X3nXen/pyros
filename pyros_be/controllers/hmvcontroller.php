<?php

require_once __DIR__ . "/../database.php";
require_once __DIR__ . "/../services/hmvcalculation.php";

class HMVController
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
            $this->handleGetSystem($_GET['id']);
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

    private function handleGetSystem($id)
    {
        try {
            $db = Database::getConnection();
            $sql = "SELECT * FROM hmv_systems WHERE id=:id";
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
            $db = Database::getConnection();
            $projectId = $_GET['project_id'];
            $stmt = $db->prepare("SELECT id, name FROM hmv_systems WHERE project_id=:projectId");
            $stmt->execute([
                ":projectId" => $projectId
            ]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            http_response_code(200);
            echo json_encode([
                "success:" => true,
                "message" => $data
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis hiba: ' . $e->getMessage()
            ]);
        }
    }

    private function handlePut($data)
    {
        $name = $data['name'] ?? null;
        $complex_id = $data['complex'] ?? null;
        $zone_name = $data['zoneName'] ?? null;
        $zone_usage = $data['zoneUsage'] ?? null;
        $standing_id = $data['standing'] ?? null;
        $type = $data['type'] ?? null;
        $amount = $data['amount'] ?? null;
        $regulation = $data['regulation'] ?? null;
        $servicedSize = $data['servicedSize'] ?? null;
        $circulation = $data['circulation'] ?? false;
        $containment = $data['containment'] ?? false;
        $id = $data['id'] ?? null;
        if (!$id || $name == null || $complex_id == null || $zone_name == null || $standing_id == null || $type == null || $amount == null || $regulation == null) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Hiányzó adat'
            ]);
        }

        $db = null;
        $qf = 0;

        try {
            $db = Database::getConnection();
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT standing_id FROM hmv_systems WHERE id=:id");
            $stmt->execute([":id" => $id]);
            $standingToUpdate = $stmt->fetchColumn();

            $stmt = $db->prepare("UPDATE standings SET consumption=null WHERE id=:standingId AND measurement_type='VIRTUAL'");
            $stmt->execute([":standingId" => $standingToUpdate]);

            $stmt = $db->prepare("SELECT measurement_type FROM standings WHERE id=:standingId");
            $stmt->execute([
                ":standingId" => $standing_id
            ]);
            $standingType = $stmt->fetchColumn();

            $qf = calculateHMVQf($zone_usage, $containment, $circulation, $servicedSize, $type);

            if ($standingType == "VIRTUAL") {
                $consumption = json_encode(["total" => $qf]);
                $stmt = $db->prepare("UPDATE standings SET consumption=:consumption_json WHERE id=:standing_id");
                $stmt->execute([
                    ":consumption_json" => $consumption,
                    ":standing_id" => $standing_id
                ]);
            }

            $stmt = $db->prepare("UPDATE hmv_systems SET name=:name, complex_id=:complexId, zone_name=:zoneName, zone_usage=:zoneUsage, standing_id=:standingId, type=:type, amount=:amount, serviced_size=:servicedSize, regulation=:regulation, circulation=:circulation, containment=:containment, qf=:qf WHERE id=:id");

            $stmt->execute([
                ":name" => $name,
                ":complexId" => $complex_id,
                ":zoneName" => $zone_name,
                ":zoneUsage" => $zone_usage,
                ":standingId" => $standing_id,
                ":type" => $type,
                ":amount" => $amount,
                ":servicedSize" => $servicedSize,
                ":regulation" => $regulation,
                ":circulation" => (int) $circulation,
                ":containment" => (int) $containment,
                ":qf" => $qf,
                ":id" => $id
            ]);

            $db->commit();

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'HMV rendszer sikeresen elmentve!',
                'id' => $id
            ]);


        } catch (PDOException $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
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
        $complex_id = $data['complex'] ?? null;
        $zone_name = $data['zoneName'] ?? null;
        $zone_usage = $data['zoneUsage'] ?? null;
        $standing_id = $data['standing'] ?? null;
        $type = $data['type'] ?? null;
        $amount = $data['amount'] ?? null;
        $regulation = $data['regulation'] ?? null;
        $servicedSize = $data['servicedSize'] ?? null;
        $circulation = $data['circulation'] ?? false;
        $containment = $data['containment'] ?? false;
        $projectId = $data['projectId'] ?? null;

        if ($name == null || $complex_id == null || $zone_name == null || $standing_id == null || $type == null || $amount == null || $regulation == null || $projectId == null) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Hiányzó adat'
            ]);
        }

        $db = null;
        $qf = 0;

        try {
            $db = Database::getConnection();
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT measurement_type FROM standings WHERE id=:standingId");
            $stmt->execute([
                ":standingId" => $standing_id
            ]);
            $standingType = $stmt->fetchColumn();

            $qf = calculateHMVQf($zone_usage, $containment, $circulation, $servicedSize, $type);

            if ($standingType == "VIRTUAL") {
                $consumption = json_encode(["total" => $qf]);
                $stmt = $db->prepare("UPDATE standings SET consumption=:consumption_json WHERE id=:standing_id");
                $stmt->execute([
                    ":consumption_json" => $consumption,
                    ":standing_id" => $standing_id
                ]);
            }

            $stmt = $db->prepare("INSERT INTO hmv_systems(
            name, complex_id, zone_name, zone_usage, standing_id, type, amount, serviced_size, regulation, circulation, containment, qf, project_id) 
            VALUES (:name, :complexId, :zoneName, :zoneUsage, :standingId, :type, :amount, :servicedSize, :regulation, :circulation, :containment, :qf, :projectId)");
            $stmt->execute([
                ":name" => $name,
                ":complexId" => $complex_id,
                ":zoneName" => $zone_name,
                ":zoneUsage" => $zone_usage,
                ":standingId" => $standing_id,
                ":type" => $type,
                ":amount" => $amount,
                ":servicedSize" => $servicedSize,
                ":regulation" => $regulation,
                ":circulation" => (int) $circulation,
                ":containment" => (int) $containment,
                ":qf" => $qf,
                ":projectId" => $projectId
            ]);

            $insertedId = $db->lastInsertId();

            $db->commit();

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'HMV rendszer sikeresen elmentve!',
                'id' => $insertedId
            ]);


        } catch (PDOException $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis hiba: ' . $e->getMessage()
            ]);
        }
    }
}