<?php

require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../services/lightingcalculation.php';
require_once __DIR__ . '/../services/uuidgenerator.php';

class LightingController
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

    private function handleGetSystem($link)
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT * FROM lighting_systems WHERE link=:link');
            $stmt->execute([
                ':link' => $link
            ]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $systemData = [];
            foreach ($data as $system_row) {
                if (!isset($system['complex'])) {
                    $systemData['complex'] = $system_row['complex'];
                }
                $systemData['systems'][] = [
                    'id' => $system_row['id'],
                    'building' => $system_row['building'],
                    'zone' => $system_row['name'],
                    'size' => $system_row['size'],
                    'solution' => $system_row['solution'],
                    'dim' => $system_row['dim'],
                    'zoneUsage' => $system_row['zone_usage'],
                    'regulation' => $system_row['regulation'],
                    'naturalLight' => $system_row['natural_light'],
                    'emergency' => $system_row['emergency'] == 1,
                    'standBy' => $system_row['standby'] == 1,
                    'standing' => $system_row['standing']
                ];
            }

            http_response_code(200);
            echo json_encode($systemData);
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
            $sql = "SELECT * FROM lighting_systems WHERE project_id=:projectId";
            $stmt = $db->prepare($sql);

            $stmt->execute([
                ':projectId' => $projectId
            ]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $stmt = $db->prepare("SELECT DISTINCT link FROM lighting_systems WHERE project_id=:projectId");
            $stmt->execute([':projectId' => $projectId]);
            $links = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $systemsData = [];
            foreach ($links as $link) {
                $system = [];
                foreach ($data as $system_row) {
                    if ($system_row['link'] != $link)
                        break;
                    if (!isset($system['complex'])) {
                        $system['complex'] = $system_row['complex'];
                    }
                    $system['systems'][] = [
                        'id' => $system_row['id'],
                        'building' => $system_row['building'],
                        'zone' => $system_row['name'],
                        'size' => $system_row['size'],
                        'solution' => $system_row['solution'],
                        'dim' => $system_row['dim'],
                        'zoneUsage' => $system_row['zone_usage'],
                        'regulation' => $system_row['regulation'],
                        'naturalLight' => $system_row['natural_light'],
                        'emergency' => $system_row['emergency'] == 1,
                        'standBy' => $system_row['standby'] == 1,
                        'standing' => $system_row['standing']
                    ];
                }
                $systemsData[] = $system;
            }


            http_response_code(200);
            echo json_encode($systemsData);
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
        $db = null;
        if (!$data) {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Nincs megadott adat'
            ]);
        }

        $ids = [];

        try {
            $db = Database::getConnection();
            $db->beginTransaction();
            $link = $data['link'];
            foreach ($data['systems'] as $system) {
                $id = $system['id'] ?? null;
                $zoneName = $system['zone'] ?? null;
                $size = $system['size'] ?? null;
                $solution = $system['solution'] ?? null;
                $dim = $system['dim'] ?? null;
                $zoneUsage = $system['zoneUsage'] ?? null;
                $regulation = $system['regulation'] ?? null;
                $naturalLight = $system['naturalLight'] ?? null;
                $emergency = $system['emergency'] ?? null;
                $standBy = $system['standBy'] ?? null;
                $standing = $system['standing'] ?? null;
                $complex = $data['complex'] ?? null;
                $building = $system['building'] ?? null;
                if (!$id || !$zoneName || !$size || !$solution || !$dim || !$zoneUsage || !$regulation || !$naturalLight || $emergency === null || $standBy === null || $standBy === null || $complex === null || $building === null) {
                    http_response_code(500);
                    echo json_encode(['status' => 'error', 'message' => 'Hiányzó kötelező mezők!']);
                }

                $stmt = $db->prepare("UPDATE standings SET consumption=null WHERE measurement_type='VIRTUAL' AND id=(SELECT standing FROM lighting_systems WHERE id=:id");
                $stmt->execute([':id' => $id]);

                $calculated = calculateValues($system);
                $sql = "UPDATE lighting_systems SET 
                    name=:name, 
                    size=:size, 
                    solution=:solution, 
                    dim=:dim, 
                    zone_usage=:usage, 
                    regulation=:regulation, 
                    natural_light=:natural,
                    emergency=:emergency,
                    standby=:standby,
                    specific_sum=:specific,
                    yearly_sum=:sum,
                    standing=:standing,
                    complex=:complex,
                    building=:building WHERE id=:id";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    ':name' => $zoneName,
                    ':size' => $size,
                    ':solution' => $solution,
                    ':dim' => $dim,
                    ':usage' => $zoneUsage,
                    ':regulation' => $regulation,
                    ':natural' => $naturalLight,
                    ':emergency' => (int) $emergency,
                    ':standby' => (int) $standBy,
                    ':specific' => $calculated['specific'],
                    ':sum' => $calculated['sum'],
                    ':standing' => $standing,
                    ':complexId' => $complex,
                    ':buildingId' => $building,
                    ':id' => $id
                ]);
                $stmt = $db->prepare("SELECT consumption FROM standings WHERE id=:standingId");
                $stmt->execute([
                    ':standingId' => $standing
                ]);
                $consumption = json_decode($stmt->fetchColumn());
                if (!$consumption || $consumption == null) {
                    $consumption = [];
                }
                if (!isset($consumption['total'])) {
                    $consumption['total'] = 0;
                }
                $consumption['total'] += $calculated['sum'];
                $jsonConsumption = json_encode($consumption);
                $stmt = $db->prepare("UPDATE standings SET consumption=:consumption WHERE id=:standingId AND measurement_type='VIRTUAL'");
                $stmt->execute([
                    ':standingId' => $standing,
                    ':consumption' => $jsonConsumption
                ]);
            }

            $db->commit();
            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Világítási rendszerek sikeresen elmentve', 'id' => $link]);
        } catch (Exception $error) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis hiba: ' . $error->getMessage()
            ]);
        }
    }

    private function handlePost($data)
    {
        $db = null;
        $link = guidv4();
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
            foreach ($data['systems'] as $system) {
                $zoneName = $system['zone'] ?? null;
                $size = $system['size'] ?? null;
                $solution = $system['solution'] ?? null;
                $dim = $system['dim'] ?? null;
                $zoneUsage = $system['zoneUsage'] ?? null;
                $regulation = $system['regulation'] ?? null;
                $naturalLight = $system['naturalLight'] ?? null;
                $emergency = $system['emergency'] ?? null;
                $standBy = $system['standBy'] ?? null;
                $standing = $system['standing'] ?? null;
                $complex = $data['complex'] ?? null;
                $building = $system['building'] ?? null;
                if (!$zoneName || !$size || !$solution || !$dim || !$zoneUsage || !$regulation || !$naturalLight || $emergency === null || $standBy === null || $standBy === null || $complex === null || $building === null) {
                    http_response_code(500);
                    echo json_encode(['status' => 'error', 'message' => 'Hiányzó kötelező mezők!']);
                }

                $calculated = calculateValues($system);
                $sql = "INSERT INTO lighting_systems (link, 
            name, 
            size, 
            solution, 
            dim, 
            zone_usage, 
            regulation, 
            natural_light, 
            emergency, 
            standby, 
            specific_sum, 
            yearly_sum,
            project_id, standing, complex, building) VALUES (:link, :name, :size, :solution, :dim, :usage, :regulation, :natural, :emergency, :standby, :specific, :sum, :projectId, :standing, :complexId, :buildingId)";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    ':link' => $link,
                    ':name' => $zoneName,
                    ':size' => $size,
                    ':solution' => $solution,
                    ':dim' => $dim,
                    ':usage' => $zoneUsage,
                    ':regulation' => $regulation,
                    ':natural' => $naturalLight,
                    ':emergency' => (int) $emergency,
                    ':standby' => (int) $standBy,
                    ':specific' => $calculated['specific'],
                    ':sum' => $calculated['sum'],
                    ':projectId' => $projectId,
                    ':standing' => $standing,
                    ':complexId' => $complex,
                    ':buildingId' => $building
                ]);
                $stmt = $db->prepare("SELECT consumption FROM standings WHERE id=:standingId");
                $stmt->execute([
                    ':standingId' => $standing
                ]);
                $consumption = json_decode($stmt->fetchColumn());
                if (!$consumption || $consumption == null) {
                    $consumption = [];
                }
                if (!isset($consumption['total'])) {
                    $consumption['total'] = 0;
                }
                $consumption['total'] += $calculated['sum'];
                $jsonConsumption = json_encode($consumption);
                $stmt = $db->prepare("UPDATE standings SET consumption=:consumption WHERE id=:standingId AND measurement_type='VIRTUAL'");
                $stmt->execute([
                    ':standingId' => $standing,
                    ':consumption' => $jsonConsumption
                ]);
            }

            $db->commit();
            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Világítási rendszerek sikeresen elmentve', 'id' => $link]);
        } catch (Exception $error) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Adatbázis hiba: ' . $error->getMessage()
            ]);
        }
    }
}