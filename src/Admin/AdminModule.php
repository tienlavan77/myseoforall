<?php
/**
 * Registers the Vietnamese settings and health screen for site administrators.
 *
 * Hooks are attached only when WordPress is loaded, and every rendered value is
 * escaped at output so the foundation remains safe before feature modules exist.
 */

declare(strict_types=1);

namespace MySeoForAll\Admin;

use MySeoForAll\AI\AiSettingsController;
use MySeoForAll\AI\AiSettingsRepository;
use MySeoForAll\Core\Configuration\Configuration;
use MySeoForAll\Core\Contracts\Module;
use MySeoForAll\Core\Environment\EnvironmentCheck;
use MySeoForAll\Infrastructure\WordPress\OptionStore;
use MySeoForAll\MCP\AgentRuntimeConfig;
use MySeoForAll\MCP\McpSettingsRepository;
use MySeoForAll\MCP\NodeProcessManager;

// Defines AdminModule class behavior for AdminModule.php.
final class AdminModule implements Module
{
    /**
     * Captures the configuration, environment checker, and option boundary owned by admin screens.
     */
    private $healthProvider;
    private ?McpSettingsRepository $mcpSettings;
    private ?NodeProcessManager $nodeProcess;
    private ?AgentRuntimeConfig $agentRuntimeConfig;
    private $mcpConnectionProbe;
    private $nonceChecker;
    private ?\MySeoForAll\Core\HookDispatcher $dispatcher;
    private $capabilityChecker;
    private ?AiSettingsController $aiController;

    /**
     * Capture configuration, environment, options, and optional diagnostic wiring.
     * The provider returns an already-redacted snapshot and is never used during settings persistence.
     * @param Configuration $configuration
     * @param EnvironmentCheck $environment
     * @param OptionStore $options
     * @param callable|null $healthProvider
     * @param \MySeoForAll\Core\HookDispatcher|null $dispatcher
     * @return void
     */
    public function __construct(
        private Configuration $configuration,
        private EnvironmentCheck $environment,
        private OptionStore $options,
        $healthProvider = null,
        ?\MySeoForAll\Core\HookDispatcher $dispatcher = null,
        ?callable $capabilityChecker = null,
        ?AiSettingsController $aiController = null,
        ?McpSettingsRepository $mcpSettings = null,
        ?NodeProcessManager $nodeProcess = null,
        ?callable $mcpConnectionProbe = null,
        ?callable $nonceChecker = null,
        ?AgentRuntimeConfig $agentRuntimeConfig = null
    ) {
        $this->aiController = $aiController;
        $this->mcpSettings = $mcpSettings;
        $this->nodeProcess = $nodeProcess;
        $this->agentRuntimeConfig = $agentRuntimeConfig;
        $this->mcpConnectionProbe = $mcpConnectionProbe;
        $this->nonceChecker = $nonceChecker;
        $this->healthProvider = is_callable($healthProvider) ? $healthProvider : null;
        $this->dispatcher = $dispatcher;
        $this->capabilityChecker = $capabilityChecker;
    }

    /**
     * Registers the module's settings service boundary for future admin features.
     */
    public function register(): void
    {
        // Configuration is composed by the root; this hook keeps the lifecycle explicit.
    }

    /**
     * Registers settings and menu hooks when the WordPress admin API is available.
     */
    public function boot(): void
    {
        if ($this->dispatcher === null || !$this->dispatcher->canDispatch()) {
            return;
        }

        if ($this->dispatcher !== null) {
            $this->dispatcher->addAction('admin_menu', [$this, 'registerMenu']);
            $this->dispatcher->addAction('admin_init', [$this, 'registerSettings']);
            if ($this->mcpSettings !== null) {
                $this->dispatcher->addAction('admin_post_myseo_mcp_settings', [$this, 'handleWordPressMcpAction']);
            }
            if ($this->aiController !== null) {
                $this->aiController->register($this->dispatcher);
            }
        }
    }

    /**
     * Reports whether the admin module can provide its settings and health screens.
     */
    public function isAvailable(): bool
    {
        return $this->dispatcher !== null ? $this->dispatcher->canDispatch() : function_exists('add_action');
    }

    /**
     * Returns the module health state without exposing configuration secrets.
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        return [
            'name' => 'admin',
            'available' => $this->isAvailable(),
            'message' => $this->isAvailable() ? 'Settings và Health Check sẵn sàng.' : 'WordPress admin chưa sẵn sàng.',
            'write_allowed' => false,
            'frontend_owned' => false,
        ];
    }

    /**
     * Adds the site-scoped settings page with the configured capability policy.
     */
    public function registerMenu(): void
    {
        if (! function_exists('add_options_page')) {
            return;
        }

        add_options_page(
            'My SEO For All',
            'My SEO For All',
            'manage_options',
            'myseo-for-all',
            [$this, 'renderPage']
        );
    }

    /**
     * Registers the namespaced option with WordPress settings APIs.
     */
    public function registerSettings(): void
    {
        if (! function_exists('register_setting')) {
            return;
        }

        register_setting('myseo_for_all', Configuration::OPTION_KEY, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitizeSettings'],
            'default' => Configuration::defaults(),
        ]);
    }

    /**
     * Sanitizes only the foundation settings fields before persistence.
     *
     * @param mixed $value
     * @return array<string, mixed>
     */
    public function sanitizeSettings(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $configuration = new Configuration($value);

        return $configuration->all();
    }

    /**
     * Renders the minimal Vietnamese settings and health view with nonce protection.
     */
    public function renderPage(): void
    {
        $allowed = is_callable($this->capabilityChecker)
            ? (($this->capabilityChecker)('manage_options') === true)
            : (function_exists('current_user_can') && current_user_can('manage_options'));
        if (!$allowed) {
            return;
        }

        $diagnostics = is_callable($this->healthProvider) ? ($this->healthProvider)() : [];
        $statuses = is_array($diagnostics['environment'] ?? null)
            ? $diagnostics['environment'] : $this->environment->evaluate();
        $aiState = $this->aiController !== null ? $this->aiController->viewState() : [];

        echo '<style id="myseo-for-all-admin-styles">'
            . '.myseo-admin{max-width:1200px}.myseo-admin h1{font-weight:600;letter-spacing:-.01em}.myseo-admin__intro{color:#50575e;font-size:14px;line-height:1.6;margin:8px 0 24px;max-width:760px}'
            . '.myseo-card{background:#fff;border:1px solid #dcdcde;border-radius:6px;box-shadow:0 1px 2px rgba(0,0,0,.04);margin:0 0 24px;padding:24px 28px}'
            . '.myseo-card h2{font-size:18px;line-height:1.4;margin:0 0 8px;padding:0}.myseo-card__hint{color:#646970;line-height:1.55;margin:0 0 22px}'
            . '.myseo-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px 28px}'
            . '.myseo-field{display:flex;flex-direction:column;gap:7px;font-weight:600;color:#1d2327;line-height:1.4}'
            . '.myseo-field input[type=text],.myseo-field input[type=url],.myseo-field input[type=password],.myseo-field input[type=number],.myseo-field select{box-sizing:border-box;max-width:none;width:100%}'
            . '.myseo-field input:focus{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;outline:2px solid transparent}'
            . '.myseo-field--check{display:flex;flex-direction:row;align-items:center;gap:8px;grid-column:1/-1;font-weight:600}'
            . '.myseo-field--check input{margin:0}.myseo-field .description{color:#646970;font-weight:400;line-height:1.45;margin:0}'
            . '.myseo-status{background:#f0f6fc;border:1px solid #c5d9ed;border-left:4px solid #2271b1;border-radius:2px;color:#1d2327;line-height:1.5;margin:22px 0 0;padding:11px 14px}.myseo-status[data-status=success]{background:#edfaef;border-color:#b7dfba;border-left-color:#16833a}.myseo-status[data-status=error]{background:#fcf0f1;border-color:#e0b8bc;border-left-color:#b32d2e}'
            . '.myseo-health-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 16px;list-style:none;margin:0;padding:0}'
            . '.myseo-health-grid li{background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;line-height:1.5;margin:0;padding:12px 14px}'
            . '.myseo-health-grid strong{display:block;color:#1d2327;margin-bottom:3px;text-transform:capitalize}'
            . '.myseo-admin .submit{margin:22px 0 0;padding:0}.myseo-admin .submit input{margin:0}'
            . '.myseo-card--secondary{background:#f9f9f9}.myseo-card--secondary .submit{margin-top:16px}'
            . '@media (max-width:782px){.myseo-fields,.myseo-health-grid{grid-template-columns:1fr}.myseo-card{padding:18px 16px}.myseo-admin__intro{margin-bottom:18px}}'
            . '</style>';
        echo '<div class="wrap myseo-admin"><h1>' . $this->escapeHtml('My SEO For All') . '</h1>';
        echo '<p class="myseo-admin__intro">' . $this->escapeHtml('Cấu hình AI và theo dõi khả năng tương thích ngay trong khu vực quản trị WordPress.') . '</p>';
        echo '<section class="myseo-card"><h2>' . $this->escapeHtml('AI settings') . '</h2>';
        echo '<p class="myseo-card__hint">' . $this->escapeHtml('Các khóa bí mật không được hiển thị lại sau khi lưu.') . '</p>';
        $aiStatus = isset($_GET['ai_status']) && is_scalar($_GET['ai_status']) ? (string) $_GET['ai_status'] : null;
        $aiReason = isset($_GET['ai_reason']) && is_scalar($_GET['ai_reason']) ? (string) $_GET['ai_reason'] : null;
        $invalidMessages = [
            'invalid_base_url' => 'URL gateway không hợp lệ.', 'invalid_auth_scheme' => 'Auth scheme không hợp lệ.',
            'invalid_settings_type' => 'Kiểu cấu hình không hợp lệ.', 'invalid_default_model' => 'Default model không hợp lệ.',
            'invalid_model_id' => 'Allowed models chứa model không hợp lệ.', 'invalid_model_allowlist' => 'Danh sách Allowed models không hợp lệ hoặc vượt quá 20 model.',
            'allowed_models' => 'Danh sách Allowed models không hợp lệ.', 'invalid_api_key' => 'API key không hợp lệ.',
            'invalid_key_type' => 'Kiểu API key không hợp lệ.', 'clear_and_api_key' => 'Không thể vừa nhập API key mới vừa chọn xóa API key.',
            'clear_api_key' => 'Yêu cầu xóa API key không hợp lệ.', 'invalid_limits' => 'Timeout hoặc retries nằm ngoài giới hạn cho phép.',
            'timeout_seconds' => 'Timeout nằm ngoài giới hạn 5–60 giây.', 'max_retries' => 'Retries nằm ngoài giới hạn 0–2.',
            'encryption_unavailable' => 'Môi trường chưa đủ khóa mã hóa để bảo vệ API key.', 'expected_revision' => 'Dữ liệu biểu mẫu không hợp lệ; hãy tải lại trang rồi thử lại.',
            'request_type' => 'Dữ liệu biểu mẫu không hợp lệ; hãy tải lại trang rồi thử lại.', 'ai_enabled' => 'Dữ liệu biểu mẫu không hợp lệ; hãy tải lại trang rồi thử lại.',
        ];
        $corruptionReasons = ['', 'option_not_array', 'unknown_key', 'invalid_revision_or_schema', 'invalid_settings_type', 'invalid_limits', 'invalid_model_allowlist', 'invalid_model_id', 'invalid_default_model', 'invalid_base_url', 'invalid_credential_envelope'];
        $bannerMessage = null;
        if ($aiStatus === 'saved' && $aiReason === '') {
            $bannerMessage = ['myseo-status--success', 'Đã lưu cấu hình AI.'];
        } elseif ($aiStatus === 'invalid' && is_string($aiReason) && array_key_exists($aiReason, $invalidMessages)) {
            $bannerMessage = ['myseo-status--error', $invalidMessages[$aiReason]];
        } elseif (in_array($aiStatus, ['rejected_capability', 'rejected_nonce', 'revision_mismatch', 'read_only_environment', 'storage_failed'], true)) {
            $pairs = [
                'rejected_capability' => ['', 'capability', 'Bạn không có quyền thực hiện thao tác này.'],
                'rejected_nonce' => ['', 'nonce', 'Phiên biểu mẫu không hợp lệ hoặc đã hết hạn; hãy tải lại trang rồi thử lại.'],
                'revision_mismatch' => ['', 'revision_mismatch', 'Cấu hình đã thay đổi; hãy tải lại trang rồi thử lại.'],
                'read_only_environment' => ['', 'read_only_environment', 'API key do môi trường quản lý và không thể thay đổi hoặc xóa tại đây.'],
                'storage_failed' => ['', 'storage_failed', 'Không thể ghi cấu hình AI vào cơ sở dữ liệu.'],
            ][$aiStatus];
            if ($aiReason === $pairs[0] || $aiReason === $pairs[1]) $bannerMessage = ['myseo-status--error', $pairs[2]];
        } elseif ($aiStatus === 'corrupted' && is_string($aiReason) && in_array($aiReason, $corruptionReasons, true)) {
            $bannerMessage = ['myseo-status--error', 'Không thể đọc hoặc ghi đè cấu hình AI đang bị hỏng.'];
        }
        if ($bannerMessage !== null) {
            $bannerType = $bannerMessage[0] === 'myseo-status--success' ? 'success' : 'error';
            echo '<p class="myseo-status ' . $this->escapeHtml($bannerMessage[0]) . '" data-status="' . $this->escapeHtml($bannerType) . '">' . $this->escapeHtml($bannerMessage[1]) . '</p>';
        }
        echo '<form method="post" action="' . $this->escapeHtml(function_exists('admin_url') ? (string) admin_url('admin-post.php') : 'admin-post.php') . '">';
        echo '<input type="hidden" name="action" value="myseo_save_ai_settings">';
        echo '<input type="hidden" name="ai_enabled_present" value="1">';
        echo '<input type="hidden" name="expected_revision" value="' . $this->escapeHtml((string) ($aiState['revision'] ?? 0)) . '">';
        if (function_exists('wp_nonce_field')) {
            wp_nonce_field('myseo_save_ai_settings');
        }
        echo '<div class="myseo-fields">';
        echo '<label class="myseo-field myseo-field--check"><input type="checkbox" name="ai_enabled" value="1" ' . (($aiState['ai_enabled'] ?? false) === true ? 'checked' : '') . '> <span>AI enabled</span></label>';
        echo '<label class="myseo-field"><span>Base URL</span><input type="url" name="base_url" value="' . $this->escapeHtml((string) ($aiState['base_url'] ?? '')) . '"></label>';
        $authScheme = (string) ($aiState['auth_scheme'] ?? 'x_api_key');
        echo '<label class="myseo-field"><span>Auth scheme</span><select name="auth_scheme"><option value="x_api_key" ' . ($authScheme === 'x_api_key' ? 'selected' : '') . '>x_api_key</option><option value="bearer" ' . ($authScheme === 'bearer' ? 'selected' : '') . '>bearer</option></select></label>';
        echo '<label class="myseo-field"><span>Default model</span><input type="text" name="default_model" value="' . $this->escapeHtml((string) ($aiState['default_model'] ?? '')) . '"></label>';
        echo '<label class="myseo-field"><span>Allowed models</span><input type="text" name="allowed_models" value="' . $this->escapeHtml(implode(',', is_array($aiState['allowed_models'] ?? null) ? $aiState['allowed_models'] : [])) . '"><small class="description">Phân tách bằng dấu phẩy; tối đa 20 model. Default model luôn được phép dùng.</small></label>';
        echo '<label class="myseo-field"><span>Timeout (seconds)</span><input type="number" name="timeout_seconds" value="' . $this->escapeHtml((string) ($aiState['timeout_seconds'] ?? 20)) . '" min="5" max="60"></label>';
        echo '<label class="myseo-field"><span>Retries</span><input type="number" name="max_retries" value="' . $this->escapeHtml((string) ($aiState['max_retries'] ?? 1)) . '" min="0" max="2"></label>';
        $credentialStatus = (string) ($aiState['credential_status'] ?? 'unknown');
        $credentialValue = in_array($credentialStatus, ['configured', 'environment'], true) ? AiSettingsRepository::API_KEY_MASK : '';
        echo '<label class="myseo-field"><span>API key</span><input type="password" name="api_key" value="' . $this->escapeHtml($credentialValue) . '" autocomplete="new-password"><small class="description">Để trống hoặc giữ nguyên dấu chấm để giữ khóa hiện tại.</small></label>';
        echo '<label class="myseo-field myseo-field--check"><input type="checkbox" name="clear_api_key" value="1"> <span>Xóa API key đã lưu</span><small class="description">Chỉ chọn khi muốn xóa vĩnh viễn khóa đã lưu trong cơ sở dữ liệu.</small></label>';
        echo '<p class="myseo-card__hint">Credential status: ' . $this->escapeHtml($credentialStatus) . '</p>';
        echo '</div>';
        if (function_exists('submit_button')) {
            submit_button('Lưu AI settings');
        }
        echo '</form></section>';
        echo '<section class="myseo-card"><h2>' . $this->escapeHtml('Health Check') . '</h2>';
        echo '<p class="myseo-card__hint">' . $this->escapeHtml('Trạng thái môi trường và các module được đọc từ runtime hiện tại.') . '</p>';
        echo '<ul class="myseo-health-grid">';
        foreach (['php', 'wordpress', 'woocommerce', 'mbstring'] as $key) {
            $status = is_array($statuses[$key] ?? null) ? $statuses[$key] : [];
            $label = $key;
            $compatible = in_array($status['compatible'] ?? null, [true, false, 'unknown'], true)
                ? $status['compatible'] : 'unknown';
            $installation = in_array($status['installation'] ?? null, ['installed', 'absent', 'unknown'], true)
                ? $status['installation'] : 'unknown';
            $activation = in_array($status['activation'] ?? null, ['active', 'inactive', 'unknown'], true)
                ? $status['activation'] : 'unknown';
            $fallback = ($status['fallback'] ?? false) === true;
            if ($compatible === false) {
                $message = $key . ' chưa tương thích.';
            } elseif ($key === 'mbstring' && ($fallback || $installation === 'absent')) {
                $message = 'mbstring thiếu; đang dùng fallback UTF-8 deterministic.';
            } elseif ($installation === 'unknown' || $activation === 'unknown' || $compatible === 'unknown') {
                $message = $key . ' chưa đủ bằng chứng runtime.';
            } elseif ($activation === 'inactive') {
                $message = $key . ' đã cài nhưng chưa kích hoạt.';
            } else {
                $message = $key . ' sẵn sàng.';
            }
            echo '<li><strong>' . $this->escapeHtml($label) . '</strong>: '
                . $this->escapeHtml($message) . '</li>';
        }
        foreach (['admin', 'woocommerce', 'seo', 'rank_math'] as $key) {
            $module = [];
            foreach (($diagnostics['modules'] ?? []) as $candidate) {
                if (is_array($candidate) && ($candidate['name'] ?? null) === $key) {
                    $module = $candidate;
                    break;
                }
            }
            $available = ($module['available'] ?? false) === true;
            $message = $key === 'rank_math'
                ? 'Rank Math chỉ được đọc thụ động; chưa chứng minh tương thích.'
                : ($available ? $key . ' sẵn sàng.' : $key . ' chưa sẵn sàng.');
            echo '<li><strong>' . $this->escapeHtml($key) . '</strong>: '
                . $this->escapeHtml($message) . '</li>';
        }
        foreach (['title_meta', 'json_ld', 'sitemap', 'ai_draft'] as $output) {
            $decision = is_array(($diagnostics['coexistence']['outputs'] ?? [])[$output] ?? null)
                ? $diagnostics['coexistence']['outputs'][$output] : [];
            $risk = in_array($decision['duplicate_risk'] ?? null, ['none', 'possible', 'blocked'], true)
                ? $decision['duplicate_risk'] : 'possible';
            $owner = in_array($decision['owner'] ?? null, [
                'unknown', 'myseo_for_all', 'rank_math', 'yoast_seo', 'aioseo', 'seopress', 'the_seo_framework',
            ], true) ? $decision['owner'] : 'unknown';
            $state = in_array($decision['state'] ?? null, ['owned', 'unknown', 'conflict'], true)
                ? $decision['state'] : 'unknown';
            echo '<li><strong>' . $this->escapeHtml($output) . '</strong>: '
                . $this->escapeHtml('owner=' . $owner . '; state=' . $state . '; duplicate_risk=' . $risk) . '</li>';
        }
        echo '</ul></section>';
        echo '<section class="myseo-card myseo-card--secondary"><h2>' . $this->escapeHtml('Cấu hình plugin') . '</h2>';
        echo '<p class="myseo-card__hint">' . $this->escapeHtml('Lưu các tùy chọn nền tảng của plugin theo phạm vi site.') . '</p>';
        echo '<form method="post" action="' . $this->escapeHtml(function_exists('admin_url') ? (string) admin_url('options.php') : 'options.php') . '">';
        if (function_exists('settings_fields')) {
            settings_fields('myseo_for_all');
        }
        if (function_exists('submit_button')) {
            submit_button('Lưu cấu hình');
        }
        echo '</form></section>';
        if ($this->mcpSettings !== null) {
            $mcp = $this->mcpSettings();
            $mcpStatus = isset($_GET['myseo_mcp_status']) && is_scalar($_GET['myseo_mcp_status']) ? (string) $_GET['myseo_mcp_status'] : '';
            $mcpCode = isset($_GET['myseo_mcp_code']) && is_scalar($_GET['myseo_mcp_code']) ? (string) $_GET['myseo_mcp_code'] : '';
            $mcpMessages = [
                'saved' => 'Đã cập nhật trạng thái MCP và Node Agent.',
                'forbidden' => 'Bạn không có quyền thực hiện thao tác này.',
                'invalid_nonce' => 'Phiên biểu mẫu không hợp lệ.',
                'proc_open_disabled' => 'Máy chủ không cho phép chạy tiến trình.',
                'node_missing' => 'Không tìm thấy Node.js khả dụng.',
                'start_timeout' => 'Node Agent không phản hồi kịp thời.',
                'start_failed' => 'Không thể khởi động Node Agent.',
                'missing_gateway_url' => 'Chưa cấu hình Gateway URL.',
                'missing_model' => 'Chưa cấu hình model AI.',
                'missing_credential' => 'Chưa cấu hình credential AI.',
                'missing_mcp_token' => 'MCP Token chưa sẵn sàng.',
                'mcp_http_401' => 'MCP Endpoint từ chối xác thực.',
                'mcp_http_403' => 'MCP Endpoint từ chối quyền truy cập.',
                'mcp_http_404' => 'Không tìm thấy MCP Endpoint.',
                'mcp_http_503' => 'MCP Endpoint chưa sẵn sàng.',
                'node_health_not_ready' => 'Node Agent chưa sẵn sàng.',
                'test_failed' => 'Kiểm tra kết nối thất bại; xem riêng MCP Endpoint và Node Agent.'
            ];
            if ($mcpStatus !== '') {
                $ok = $mcpStatus === 'ok' || $mcpStatus === 'saved';
                $message = $mcpMessages[$mcpCode !== '' ? $mcpCode : $mcpStatus] ?? ($ok ? 'Thao tác thành công.' : 'Thao tác thất bại.');
                echo '<p class="myseo-status" data-status="' . $this->escapeHtml($ok ? 'success' : 'error') . '">' . $this->escapeHtml($message) . '</p>';
                if (!$ok && in_array($mcpCode, ['proc_open_disabled', 'node_missing', 'start_timeout'], true)) {
                    echo '<p class="myseo-status" data-status="error">' . $this->escapeHtml('Gợi ý CLI: ./bin/myseo-agent start') . '</p>';
                }
            }
            if (function_exists('get_transient') && function_exists('get_current_user_id')) {
                $check = get_transient('myseo_mcp_test_result_' . (int) get_current_user_id());
                if (is_array($check)) {
                    foreach (['mcp'=>'MCP Endpoint','node'=>'Node Agent'] as $key=>$label) {
                        $item = is_array($check[$key] ?? null) ? $check[$key] : [];
                        $ok = ($item['ok'] ?? false) === true;
                        $reason = is_string($item['reason'] ?? null) ? (string) $item['reason'] : '';
                        $friendly = $mcpMessages[$reason] ?? ($ok ? 'OK' : 'Kiểm tra thất bại.');
                        echo '<p class="myseo-status" data-status="' . $this->escapeHtml($ok ? 'success' : 'error') . '">' . $this->escapeHtml($label . ': ' . $friendly) . '</p>';
                    }
                    if (is_string($check['checked_at'] ?? null)) echo '<p class="myseo-card__hint">' . $this->escapeHtml('Checked at: ' . $check['checked_at']) . '</p>';
                    if (function_exists('delete_transient')) delete_transient('myseo_mcp_test_result_' . (int) get_current_user_id());
                }
            }
            echo '<section class="myseo-card myseo-card--secondary"><h2>' . $this->escapeHtml('MCP Agent') . '</h2>';
            echo '<p class="myseo-card__hint">' . $this->escapeHtml('Chỉ Administrator được bật MCP và Node Agent. Secret không được hiển thị lại.') . '</p>';
            echo '<p>' . $this->escapeHtml('MCP: ' . (($mcp['mcp_enabled'] ?? false) ? 'bật' : 'tắt') . '; Agent: ' . (($mcp['node_agent_enabled'] ?? false) ? 'bật' : 'tắt')) . '</p>';
            $actionUrl = function_exists('admin_url') ? (string) admin_url('admin-post.php') : 'admin-post.php';
            $nonce = function_exists('wp_create_nonce') ? (string) wp_create_nonce('myseo_mcp_settings') : '';
            $form = static function (string $action, string $label) use ($actionUrl, $nonce): void {
                echo '<form method="post" action="' . htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8') . '"><input type="hidden" name="action" value="myseo_mcp_settings"><input type="hidden" name="mcp_action" value="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '"><input type="hidden" name="_wpnonce" value="' . htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') . '"><button type="submit" class="button">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</button></form>';
            };
            $form(($mcp['mcp_enabled'] ?? false) ? 'disable' : 'enable', ($mcp['mcp_enabled'] ?? false) ? 'Tắt MCP + Agent' : 'Bật MCP + Agent');
            $form(($mcp['node_agent_enabled'] ?? false) ? 'disable_agent' : 'enable_agent', ($mcp['node_agent_enabled'] ?? false) ? 'Tắt Node Agent' : 'Bật Node Agent');
            $form('test_connection', 'Test kết nối');
            $form('rotate_token', 'Tạo / Xoay vòng MCP Token');
            $tokenStatus = (($mcp['token_digest'] ?? '') !== '') ? 'Đã cấu hình (********)' : 'Chưa tạo';
            echo '<p class="myseo-card__hint">' . $this->escapeHtml('MCP Token: ' . $tokenStatus) . '</p>';
            if (function_exists('get_current_user_id') && function_exists('get_transient')) {
                $once = get_transient('myseo_mcp_token_once_' . (int) get_current_user_id());
                if (is_string($once) && $once !== '') {
                    echo '<p class="myseo-status" data-status="success">' . $this->escapeHtml('Token mới (chỉ hiển thị một lần): ' . $once) . '</p>';
                    if (function_exists('delete_transient')) delete_transient('myseo_mcp_token_once_' . (int) get_current_user_id());
                }
            }
            echo '</section>';
        }
        echo '</div>';
    }

    /**
     * Adapt the administrator MCP form to the closed action response and redirect.
     */
    public function handleWordPressMcpAction(): void
    {
        $request = function_exists('wp_unslash') ? wp_unslash($_POST ?? []) : ($_POST ?? []);
        $result = $this->handleMcpAction(is_array($request) ? $request : []);
        $action = is_array($request) ? (string) ($request['mcp_action'] ?? '') : '';
        $status = (string) ($result['status'] ?? 'error');
        $code = (string) ($result['code'] ?? '');
        if ($action === 'test_connection') {
            $failed = ($result['mcp']['ok'] ?? false) !== true || ($result['node']['ok'] ?? false) !== true;
            if ($failed) {
                $status = 'test_failed';
                $code = (string) (($result['mcp']['ok'] ?? false) !== true
                    ? ($result['mcp']['reason'] ?? 'mcp_http_503')
                    : ($result['node']['reason'] ?? 'node_health_not_ready'));
            }
        }
        $args=['myseo_mcp_status'=>$status,'myseo_mcp_code'=>$code];
        if(($result['token_once']??false)===true)$args['myseo_mcp_token_once']='1';
        $url=function_exists('admin_url')?(string)admin_url('options-general.php?page=myseo-for-all'):'options-general.php';
        if(function_exists('add_query_arg'))$url=add_query_arg($args,$url);
        if (function_exists('wp_safe_redirect')) { wp_safe_redirect($url); exit; }
    }

    /**
     * Return a redacted MCP and Node Agent settings snapshot for administrators.
     */
    public function mcpSettings(): array
    {
        return $this->mcpSettings === null ? ['mcp_enabled'=>false,'node_agent_enabled'=>false,'token_updated_at'=>null] : $this->mcpSettings->load();
    }

    /**
     * Handle an administrator-only MCP toggle with nonce and fail-closed process lifecycle.
     */
    public function handleMcpAction(array $request): array
    {
        if (!$this->isAdmin()) return ['status' => 'error', 'code' => 'forbidden', 'http_status' => 403];
        $nonce = (string) ($request['_wpnonce'] ?? $request['_ajax_nonce'] ?? '');
        if (!$this->validAdminNonce($nonce)) return ['status' => 'error', 'code' => 'invalid_nonce', 'http_status' => 403];
        $action = (string) ($request['mcp_action'] ?? '');
        if ($this->mcpSettings === null) return ['status' => 'error', 'code' => 'unavailable', 'http_status' => 503];

        if ($action === 'rotate_token') {
            $token = $this->mcpSettings->rotateToken();
            if ($this->agentRuntimeConfig !== null) $this->agentRuntimeConfig->syncMcpToken($token);
            if (function_exists('set_transient')) {
                $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
                set_transient('myseo_mcp_token_once_' . $userId, $token, 60);
            }
            return ['status' => 'ok', 'token' => $token, 'token_once' => true, 'http_status' => 200];
        }

        if ($action === 'enable' || $action === 'disable') {
            $enabled = $action === 'enable';
            if (!$enabled) {
                if ($this->nodeProcess !== null) $this->nodeProcess->stop();
                $this->mcpSettings->setEnabled(false);
                $this->mcpSettings->setNodeAgentEnabled(false);
                return ['status' => 'ok', 'mcp_enabled' => false, 'node_agent_enabled' => false, 'http_status' => 200];
            }

            if ($this->agentRuntimeConfig !== null) {
                $ready = $this->agentRuntimeConfig->buildProcessEnv();
                if (($ready['ok'] ?? false) !== true) {
                    return ['status' => 'error', 'code' => (string) ($ready['reason'] ?? 'runtime_unavailable'), 'cli_hint' => './bin/myseo-agent start', 'http_status' => 503];
                }
            }
            if ($this->nodeProcess === null) {
                return ['status' => 'error', 'code' => 'unavailable', 'cli_hint' => './bin/myseo-agent start', 'http_status' => 503];
            }

            $this->mcpSettings->setEnabled(true);
            $start = $this->nodeProcess->start();
            $health = ($start['ok'] ?? false) === true ? $this->nodeProcess->health() : ['ok' => false, 'reason' => (string) ($start['reason'] ?? 'start_failed')];
            $mcp = is_callable($this->mcpConnectionProbe) ? ($this->mcpConnectionProbe)() : ['ok' => false, 'reason' => 'unavailable'];
            if (($start['ok'] ?? false) !== true || ($health['ok'] ?? false) !== true || ($mcp['ok'] ?? false) !== true) {
                $this->nodeProcess->stop();
                $this->mcpSettings->setEnabled(false);
                $this->mcpSettings->setNodeAgentEnabled(false);
                $failure = ($start['ok'] ?? false) !== true
                    ? $start
                    : ((($health['ok'] ?? false) !== true) ? $health : $mcp);
                return ['status' => 'error', 'code' => (string) ($failure['reason'] ?? 'connection_failed'), 'cli_hint' => './bin/myseo-agent start', 'http_status' => 503];
            }
            $this->mcpSettings->setNodeAgentEnabled(true);
            return ['status' => 'ok', 'mcp_enabled' => true, 'node_agent_enabled' => true, 'http_status' => 200];
        }

        if ($action === 'enable_agent' || $action === 'disable_agent') {
            $enabled = $action === 'enable_agent';
            if ($enabled && $this->agentRuntimeConfig !== null) {
                $ready = $this->agentRuntimeConfig->buildProcessEnv();
                if (($ready['ok'] ?? false) !== true) return ['status' => 'error', 'code' => (string) ($ready['reason'] ?? 'runtime_unavailable'), 'http_status' => 503];
            }
            if ($enabled) {
                $result = $this->nodeProcess === null ? ['ok' => false, 'reason' => 'unavailable'] : $this->nodeProcess->start();
                if (($result['ok'] ?? false) !== true) return ['status' => 'error', 'code' => (string) ($result['reason'] ?? 'start_failed'), 'cli_hint' => './bin/myseo-agent start', 'http_status' => 503];
                $health = $this->nodeProcess->health();
                if (($health['ok'] ?? false) !== true) {
                    $this->nodeProcess->stop();
                    return ['status' => 'error', 'code' => (string) ($health['reason'] ?? 'node_health_not_ready'), 'cli_hint' => './bin/myseo-agent start', 'http_status' => 503];
                }
            } elseif ($this->nodeProcess !== null) {
                $this->nodeProcess->stop();
            }
            $this->mcpSettings->setNodeAgentEnabled($enabled);
            return ['status' => 'ok', 'node_agent_enabled' => $enabled, 'http_status' => 200];
        }

        if ($action === 'test_connection') {
            $mcp = is_callable($this->mcpConnectionProbe) ? ($this->mcpConnectionProbe)() : ['ok' => false, 'reason' => 'unavailable'];
            $node = $this->nodeProcess === null ? ['ok' => false, 'reason' => 'unavailable'] : $this->nodeProcess->health();
            $result = ['status' => 'ok', 'mcp' => $this->safeConnection($mcp), 'node' => $this->safeConnection($node), 'checked_at' => gmdate('c'), 'http_status' => 200];
            if (function_exists('set_transient')) {
                $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
                set_transient('myseo_mcp_test_result_' . $uid, ['mcp' => $result['mcp'], 'node' => $result['node'], 'checked_at' => $result['checked_at']], 60);
            }
            return $result;
        }
        return ['status' => 'error', 'code' => 'invalid_action', 'http_status' => 400];
    }

    /** Return only safe connection status fields for the admin diagnostics surface. */
    private function safeConnection(mixed $value): array
    {
        $value=is_array($value)?$value:[];return ['ok'=>($value['ok']??false)===true,'status'=>is_string($value['status']??null)?$value['status']:'unknown','reason'=>is_string($value['reason']??null)?preg_replace('/[^a-z0-9_:-]/i','',(string)$value['reason']):null];
    }

    /**
     * Check the administrator policy through the injected seam or WordPress capability API.
     */
    private function isAdmin(): bool { return is_callable($this->capabilityChecker) ? ($this->capabilityChecker)('manage_options')===true : function_exists('current_user_can')&&current_user_can('manage_options'); }

    /**
     * Check an admin nonce without exposing raw verification errors.
     */
    private function validAdminNonce(string $nonce): bool
    {
        if ($nonce === '') return false;
        if (is_callable($this->nonceChecker)) return (bool) ($this->nonceChecker)($nonce, 'myseo_mcp_settings');
        return function_exists('wp_verify_nonce') && (bool) wp_verify_nonce($nonce, 'myseo_mcp_settings');
    }

    /**
     * Escape diagnostic text with WordPress escaping or a deterministic standalone fallback.
     * The fallback always encodes quotes, substitutes invalid UTF-8, and never returns raw input.
     * @param string $text
     * @return string
     */
    private function escapeHtml(string $text): string
    {
        if (function_exists('esc_html')) {
            return (string) esc_html($text);
        }
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
