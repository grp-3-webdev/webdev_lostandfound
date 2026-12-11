<?php

date_default_timezone_set('Asia/Manila');

header('Content-Type: application/json');

require_once __DIR__ . '/../src/db/db.php';
require_once __DIR__ . '/../src/utils/integrationConfig.php';
require_once __DIR__ . '/../src/utils/sessionUtils.php';
require_once __DIR__ . '/../src/utils/requestUtils.php';

require_once __DIR__ . '/../src/integrations/textbeeClient.php';
require_once __DIR__ . '/../src/integrations/emailJSClient.php';
require_once __DIR__ . '/../src/integrations/semanticMatchException.php';
require_once __DIR__ . '/../src/integrations/semanticMatchClient.php';
require_once __DIR__ . '/../src/integrations/cloudflareEmbeddingClient.php';

require_once __DIR__ . '/../src/controllers/publicController.php';
require_once __DIR__ . '/../src/controllers/adminController.php';

require_once __DIR__ . '/../src/services/matchScorer.php';

require_once __DIR__ . '/../src/services/itemService.php';
require_once __DIR__ . '/../src/services/searchService.php';
require_once __DIR__ . '/../src/services/categoryService.php';
require_once __DIR__ . '/../src/services/locationService.php';
require_once __DIR__ . '/../src/services/smsService.php';
require_once __DIR__ . '/../src/services/emailService.php';
require_once __DIR__ . '/../src/services/lostReportService.php';
require_once __DIR__ . '/../src/services/claimService.php';
require_once __DIR__ . '/../src/services/claimEvidenceService.php';
require_once __DIR__ . '/../src/services/potentialMatchService.php';
require_once __DIR__ . '/../src/services/imageService.php';
require_once __DIR__ . '/../src/services/adminService.php';
require_once __DIR__ . '/../src/services/settingService.php';
require_once __DIR__ . '/../src/services/userService.php';
require_once __DIR__ . '/../src/services/passwordResetService.php';
require_once __DIR__ . '/../src/services/notificationService.php';
require_once __DIR__ . '/../src/services/accountReviewService.php';

require_once __DIR__ . '/../src/repositories/itemRepository.php';
require_once __DIR__ . '/../src/repositories/categoryRepository.php';
require_once __DIR__ . '/../src/repositories/locationRepository.php';
require_once __DIR__ . '/../src/repositories/lostReportRepository.php';
require_once __DIR__ . '/../src/repositories/claimRepository.php';
require_once __DIR__ . '/../src/repositories/claimEvidenceRepository.php';
require_once __DIR__ . '/../src/repositories/potentialMatchRepository.php';
require_once __DIR__ . '/../src/repositories/imageRepository.php';
require_once __DIR__ . '/../src/repositories/adminRepository.php';
require_once __DIR__ . '/../src/repositories/settingRepository.php';
require_once __DIR__ . '/../src/repositories/userRepository.php';
require_once __DIR__ . '/../src/repositories/passwordResetRepository.php';
require_once __DIR__ . '/../src/repositories/notificationRepository.php';

require_once __DIR__ . '/../src/entities/admin.php';
require_once __DIR__ . '/../src/entities/user.php';
require_once __DIR__ . '/../src/entities/item.php';
require_once __DIR__ . '/../src/entities/lostReport.php';
require_once __DIR__ . '/../src/entities/claim.php';
require_once __DIR__ . '/../src/entities/claimEvidence.php';

$controller = null;
$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];

try {
    if (str_starts_with($path, '/api/admin/')) {
        $controller = new AdminController(Connection::getAdminConnection());
    }

    if (str_starts_with($path, '/api/public/')) {
        $controller = new PublicController(Connection::getPublicConnection());
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

if (!$controller) {
    http_response_code(404);
    echo json_encode(['error' => 'Endpoint not found']);
    exit;
}

try {
    $controller->handleRequest($method, $path);
} catch (SemanticMatchException $e) {
    error_log('[semantic] ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['message' => 'Matching service is unavailable. Please try again shortly.']);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database operation failed']);
}
