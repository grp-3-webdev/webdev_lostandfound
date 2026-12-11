<?php

class AdminController {
    private ItemService $itemService;
    private SMSService $smsService;
    private CategoryService $categoryService;
    private LostReportService $lostReportService;
    private ClaimService $claimService;
    private PotentialMatchService $potentialMatchService;
    private ImageService $imageService;
    private LocationService $locationService;
    private AdminService $adminService;
    private SettingService $settingService;
    private UserService $userService;
    private AccountReviewService $accountReviewService;
    private PDO $connection;

    public function __construct(PDO $connection) {
        $this->connection = $connection;
        $this->itemService = new ItemService($connection);
        $this->smsService = new SMSService($connection);
        $this->categoryService = new CategoryService($connection);
        $this->lostReportService = new LostReportService($connection);
        $this->claimService = new ClaimService($connection);
        $this->potentialMatchService = new PotentialMatchService($connection);
        $this->imageService = new ImageService($connection);
        $this->locationService = new LocationService($connection);
        $this->adminService = new AdminService($connection);
        $this->settingService = new SettingService($connection);
        $this->userService = new UserService($connection);
        $this->accountReviewService = new AccountReviewService($connection);
    }

    public function handleRequest(string $method, string $path): void {
        // Ignore query parameters when matching routes.
        $path = parse_url($path, PHP_URL_PATH) ?: $path;

        $authExemptRoutes = [
            'POST /api/admin/auth/login',
            'POST /api/admin/auth/logout'
        ];

        if (!in_array("$method $path", $authExemptRoutes, true)) {
            $authError = SessionUtils::requireAdmin();

            if ($authError) {
                echo json_encode($authError);
                return;
            }

            $currentAdmin = SessionUtils::currentAdmin();

            if (
                $currentAdmin
                && $currentAdmin['role'] === 'ac_reviewer'
                && !$this->isAccountReviewerRoute($method, $path)
            ) {
                http_response_code(403);
                echo json_encode(['message' => 'You do not have permission to perform this action.']);
                return;
            }
        }


        // Auth endpoints-------------------------------------
        if ($method === 'POST' && $path === '/api/admin/auth/login') {
            echo json_encode($this->adminService->login(RequestUtils::getRequestBody()));
            return;
        }

        if ($method === 'POST' && $path === '/api/admin/auth/logout') {
            echo json_encode($this->adminService->logout());
            return;
        }

        if ($method === 'GET' && $path === '/api/admin/auth/me') {
            echo json_encode($this->adminService->getProfile(SessionUtils::currentAdminId()));
            return;
        }

        if ($method === 'GET' && $path === '/api/admin/dashboard') {
            echo json_encode($this->adminService->getDashboardCounts());
            return;
        }

        if ($method === 'PATCH' && $path === '/api/admin/auth/profile') {
            echo json_encode($this->adminService->updateAdmin(
                SessionUtils::currentAdminId(),
                RequestUtils::getRequestBody(),
                SessionUtils::currentAdminId(),
                false
            ));
            return;
        }


        // Administrator management endpoints-------------------------------------
        if ($method === 'GET' && $path === '/api/admin/admins') {
            echo json_encode($this->adminService->getAllAdmins());
            return;
        }

        if ($method === 'GET' && preg_match('#^/api/admin/admins/([0-9]+)$#', $path, $adminRoute)) {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }
            echo json_encode($this->adminService->getAdminById((int) $adminRoute[1]));
            return;
        }

        if ($method === 'POST' && $path === '/api/admin/admins/add') {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }

            echo json_encode($this->adminService->createAdmin(RequestUtils::getRequestBody()));
            return;
        }

        if ($method === 'PATCH' && str_starts_with($path, '/api/admin/admins/update/')) {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }

            $adminId = (int) str_replace('/api/admin/admins/update/', '', $path);
            echo json_encode($this->adminService->updateAdmin(
                $adminId,
                RequestUtils::getRequestBody(),
                SessionUtils::currentAdminId()
            ));
            return;
        }

        if ($method === 'DELETE' && preg_match('#^/api/admin/admins/([0-9]+)$#', $path, $adminRoute)) {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }

            echo json_encode($this->adminService->deleteAdmin(
                (int) $adminRoute[1],
                (int) SessionUtils::currentAdminId()
            ));
            return;
        }


        // Settings endpoints-------------------------------------
        if ($method === 'GET' && $path === '/api/admin/settings') {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }

            echo json_encode($this->settingService->getAllSettings());
            return;
        }

        if ($method === 'PATCH' && $path === '/api/admin/settings') {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }

            $body = RequestUtils::getRequestBody();
            $settings = $body['settings'] ?? $body;

            echo json_encode($this->settingService->updateSettings(
                is_array($settings) ? $settings : [],
                SessionUtils::currentAdminId()
            ));
            return;
        }

        if ($method === 'GET' && $path === '/api/admin/system-health') {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }

            echo json_encode($this->getSystemHealth());
            return;
        }


        // Student registration review endpoints-------------------------------------
        if ($method === 'GET' && $path === '/api/admin/registration-requests') {
            echo json_encode($this->accountReviewService->getPendingRegistrations());
            return;
        }

        if ($method === 'PATCH' && preg_match('#^/api/admin/registration-requests/(approve|reject)/([0-9]+)$#', $path, $registrationRoute)) {
            $result = $registrationRoute[1] === 'approve'
                ? $this->accountReviewService->approve(
                    (int) $registrationRoute[2],
                    (int) SessionUtils::currentAdminId()
                )
                : $this->accountReviewService->reject(
                    (int) $registrationRoute[2],
                    (int) SessionUtils::currentAdminId()
                );

            echo json_encode($result);
            return;
        }


        // Student account endpoints-------------------------------------
        if ($method === 'GET' && $path === '/api/admin/users') {
            echo json_encode($this->userService->getAllUsers());
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/student-ids/images/')) {
            $imageId = (int) str_replace('/api/admin/student-ids/images/', '', $path);
            $this->sendImage('student-id', $imageId);
            return;
        }

        if ($method === 'GET' && preg_match('#^/api/admin/users/([0-9]+)$#', $path, $userRoute)) {
            echo json_encode($this->userService->getUserWithStudentId((int) $userRoute[1]));
            return;
        }

        if ($method === 'DELETE' && preg_match('#^/api/admin/users/([0-9]+)$#', $path, $userRoute)) {
            $roleError = SessionUtils::requireAdmin(['super_admin']);
            if ($roleError) {
                echo json_encode($roleError);
                return;
            }

            echo json_encode($this->userService->deleteUser((int) $userRoute[1]));
            return;
        }


        //Lost report endpoints-------------------------------------
        if ($method === 'GET' && str_starts_with($path, '/api/admin/lost-reports/images/')) {
            $imageId = (int) str_replace('/api/admin/lost-reports/images/', '', $path);
            $this->sendImage('lost-reports', $imageId);
            return;
        }

        if ($method === 'GET' && $path === '/api/admin/lost-reports') {
            echo json_encode($this->lostReportService->getAllLostReports());
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/lost-reports/matches/')) {
            $reportCode = str_replace('/api/admin/lost-reports/matches/', '', $path);
            echo json_encode($this->potentialMatchService->getPotentialMatchesByReportCode($reportCode));
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/lost-reports/')) {
            $id = (int) str_replace('/api/admin/lost-reports/', '', $path);
            echo json_encode($this->lostReportService->getLostReportById($id));
            return;
        }

        if ($method === 'PATCH' && str_starts_with($path, '/api/admin/lost-reports/update/')) {
            $reportId = (int) str_replace('/api/admin/lost-reports/update/', '', $path);
            $result = $this->lostReportService->updateLostReport($reportId, RequestUtils::getRequestBody());
            echo json_encode($result);
            return;
        }


        //Claim endpoints-------------------------------------
        if ($method === 'GET' && $path === '/api/admin/claims') {
            echo json_encode($this->claimService->getAllClaims());
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/items/images/')) {
            $imageId = (int) str_replace('/api/admin/items/images/', '', $path);
            $this->sendImage('items', $imageId);
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/claims/images/')) {
            $imageId = (int) str_replace('/api/admin/claims/images/', '', $path);
            $this->sendImage('claims', $imageId);
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/claim-evidence/images/')) {
            $imageId = (int) str_replace('/api/admin/claim-evidence/images/', '', $path);
            $this->sendImage('claim-evidence', $imageId);
            return;
        }

        if ($method === 'PATCH' && str_starts_with($path, '/api/admin/claims/update/')) {
            $claimId = (int) str_replace('/api/admin/claims/update/', '', $path);
            $result = $this->claimService->updateClaim(
                $claimId,
                RequestUtils::getRequestBody(),
                SessionUtils::currentAdminId()
            );
            echo json_encode($result);
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/claims/')) {
            $id = (int) str_replace('/api/admin/claims/', '', $path);
            echo json_encode($this->claimService->getClaimById($id));
            return;
        }

        //Item endpoints-------------------------------------
        if ($method === 'POST' && preg_match('#^/api/admin/items/(\d+)/images$#', $path, $matches)) {
            $result = $this->itemService->addItemImages((int) $matches[1], $_FILES['images'] ?? []);
            echo json_encode($result);
            return;
        }

        if ($method === 'DELETE' && preg_match('#^/api/admin/items/(\d+)/images/(\d+)$#', $path, $matches)) {
            $result = $this->itemService->deleteItemImage((int) $matches[1], (int) $matches[2]);
            echo json_encode($result);
            return;
        }
        if ($method === 'GET' && $path === '/api/admin/items') {
            echo json_encode($this->itemService->getAllItems());
            return;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/items/')) {
            $id = (int) str_replace('/api/admin/items/', '', $path);
            echo json_encode($this->itemService->getItemById($id));
            return;
        }

        if ($method === 'POST' && $path === '/api/admin/items/add') {
            $result = $this->itemService->createItem(
                RequestUtils::getRequestData(),
                $_FILES['images'] ?? [],
                SessionUtils::currentAdminId()
            );
            echo json_encode($result);
            return;
        }

        if ($method === 'PATCH' && str_starts_with($path, '/api/admin/items/update/')) {
            $itemId = (int) str_replace('/api/admin/items/update/', '', $path);
            $result = $this->itemService->updateItem($itemId, RequestUtils::getRequestBody());
            echo json_encode($result);
            return;
        }

        // Category endpoints-------------------------------------
        if ($method === 'GET' && $path === '/api/admin/categories') {
            echo json_encode($this->categoryService->getAllCategories());
            return;
        }

        //Unused endpoint for looking up a single category, currently disabled
        //if ($method === 'GET' && str_starts_with($path, '/api/admin/categories/')) {
        //    $id = (int) str_replace('/api/admin/categories/', '', $path);
        //    echo json_encode($this->categoryService->getCategoryById($id));
        //    return;
        //}

        // Location endpoints-------------------------------------
        if ($method === 'GET' && $path === '/api/admin/locations') {
            echo json_encode($this->locationService->getAllLocations());
            return;
        }

        //Unused endpoints for adding and looking up locations, currently disabled to prevent unauthorized additions
        //if ($method === 'POST' && $path === '/api/admin/locations/add') {
        //    echo json_encode($this->locationService->createLocation(RequestUtils::getRequestBody()));
        //    return;
        //}

        //if ($method === 'GET' && str_starts_with($path, '/api/admin/locations/')) {
        //    $id = (int) str_replace('/api/admin/locations/', '', $path);
        //    echo json_encode($this->locationService->getLocationById($id));
        //    return;
        //}


        //Debugging endpoints-------------------------------------
        //Endpoints to get SMS gateway info (textbee integration)
        if ($method === 'GET' && $path === '/api/admin/sms/stats') {
            echo json_encode($this->smsService->getGatewayStats());
            return;
        }

        if ($method === 'GET' && $path === '/api/admin/sms/devices') {
            echo json_encode($this->smsService->getGatewayDevices());
            return;
        }


        //Test endpoint to check if the API is working
        if ($method === 'GET' && $path === '/api/admin/test') {
            echo json_encode($this->itemService->test());
            return;
        }

        http_response_code(404);
        echo json_encode(['error' => 'Admin endpoint not found']);
    }

    private function isAccountReviewerRoute(string $method, string $path): bool {
        $allowedRoutes = [
            'GET /api/admin/auth/me',
            'POST /api/admin/auth/logout',
            'PATCH /api/admin/auth/profile',
            'GET /api/admin/users',
            'GET /api/admin/registration-requests'
        ];

        if (in_array("$method $path", $allowedRoutes, true)) {
            return true;
        }

        if ($method === 'GET' && str_starts_with($path, '/api/admin/student-ids/images/')) {
            return true;
        }

        if ($method === 'GET' && preg_match('#^/api/admin/users/[0-9]+$#', $path)) {
            return true;
        }

        return $method === 'PATCH'
            && preg_match('#^/api/admin/registration-requests/(approve|reject)/[0-9]+$#', $path);
    }

    private function getSystemHealth(): array {
        return [
            'email' => $this->getIntegrationHealth(
                'Email notifications',
                ['emailjs_base_url', 'emailjs_service_id', 'emailjs_template_id', 'emailjs_public_key'],
                'EmailJS'
            ),
            'sms' => $this->getIntegrationHealth(
                'SMS notifications',
                ['textbee_api_key', 'textbee_base_url'],
                'TextBee'
            ),
            'semantic' => $this->getSemanticHealth(),
        ];
    }

    private function getIntegrationHealth(string $name, array $keys, string $provider): array {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->settingService->getSettingValue($key);
        }

        $missing = array_filter($values, static fn($value) => $value === null || trim($value) === '');
        $placeholders = array_filter($values, static fn($value) => $value !== null && stripos($value, 'your_') !== false);

        if (count($missing) === count($keys)) {
            return [
                'name' => $name,
                'status' => 'unconfigured',
                'summary' => "$provider is not configured yet. Add the required credentials in Settings.",
            ];
        }

        if ($placeholders !== []) {
            return [
                'name' => $name,
                'status' => 'placeholder',
                'summary' => "$provider is using placeholder credentials. Replace them in Settings before sending.",
            ];
        }

        if ($missing !== []) {
            return [
                'name' => $name,
                'status' => 'degraded',
                'summary' => "$provider is partially configured. Missing: " . implode(', ', array_keys($missing)) . '.',
            ];
        }

        return [
            'name' => $name,
            'status' => 'configured',
            'summary' => "$provider credentials are configured.",
        ];
    }

    private function getSemanticHealth(): array {
        $client = new CloudflareEmbeddingClient($this->connection);

        if (!$client->isEnabled()) {
            return [
                'name' => 'Semantic matching',
                'status' => 'unavailable',
                'summary' => 'Cloudflare Workers AI is not configured. Set CF_ACCOUNT_ID and CF_API_TOKEN.'
            ];
        }

        $health = $client->getHealth();

        if (!$health || ($health['status'] ?? null) !== 'ok') {
            return [
                'name' => 'Semantic matching',
                'status' => 'unavailable',
                'summary' => 'Cloudflare Workers AI did not answer. Writes that trigger matching will return 503.'
            ];
        }

        return [
            'name' => 'Semantic matching',
            'status' => 'running',
            'model' => $health['model'] ?? null,
            'dimensions' => $health['dimensions'] ?? null,
            'summary' => 'Cloudflare Workers AI embeddings are online.'
        ];
    }

    private function sendImage(string $entityType, int $imageId): void {
        $image = $this->imageService->getImageFile($entityType, $imageId);

        if (!$image) {
            http_response_code(404);
            echo json_encode(['message' => 'Image not found.']);
            return;
        }

        header('Content-Type: ' . $image['mime_type']);
        header('Content-Length: ' . filesize($image['file_path']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=86400');
        readfile($image['file_path']);
    }
}
