<?php namespace SkynetTechnologies\AllInOneAccessibility\Classes;

use DateTime;
use DateTimeZone;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ---------------------------------------------------------------------------
 * All in One Accessibility - API service
 * ---------------------------------------------------------------------------
 * Server-side calls to the Skynet Technologies API for the backend settings page.
 *
 * Loading never registers: fetchWidgetSettings answers {"not_registered": true}
 * for a new website. The page then calls registerDomain once, with the EU flag
 * (no_required_eu, from ipapi.co in the browser) and the backend user's name and email,
 * or the website and no-reply@<website>.
 */
class SkynetApi
{
    // Widget position for mobile (Paid Features): missing from widget-settings, see withMobileFields()
    private const MOBILE_FIELDS = [
        'is_mobile_position',
        'is_widget_custom_position_mobile',
        'widget_position_mobile',
        'widget_position_top_mobile',
        'widget_position_bottom_mobile',
        'widget_position_left_mobile',
        'widget_position_right_mobile',
        'widget_position_vertical_center_offset_mobile',
        'widget_position_horizontal_center_offset_mobile',
    ];

    // Fields of widget-setting-update-platform that the settings page sends
    private const SAVE_FIELDS = [
        'widget_position', 'is_widget_custom_position', 'is_widget_custom_size',
        'widget_color_code', 'widget_icon_type', 'widget_icon_size', 'widget_size',
        'widget_icon_size_custom', 'widget_position_right', 'widget_position_left',
        'widget_position_top', 'widget_position_bottom', 'statement_link',
        'report_problem_link', 'widget_leave_page', 'is_sound_disabled',
    ];

    private const LINK_FIELDS = ['statement_link', 'report_problem_link'];

    /* =======================================================================
     * Validation helpers
     * ===================================================================== */

    /**
     * Normalize user input such as "https://www.Example.com/shop" to "www.example.com".
     */
    public static function normalizeDomain(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        $value = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value); // scheme
        $value = preg_replace('#[/?\#].*$#', '', $value);              // path, query, hash
        $value = preg_replace('#:\d+$#', '', $value);                  // port
        return trim($value, '.');
    }

    /**
     * True for a website host: a domain name such as "example.com", or "localhost"
     * (platforms that run on a local machine). IP addresses such as "127.0.0.1" are not
     * accepted. Skynet keeps one registration per host, without the port.
     */
    public static function isValidDomain(string $domain): bool
    {
        return (bool) preg_match('/^(?:localhost|(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63})$/D', $domain);
    }

    /* =======================================================================
     * Actions called from the backend route (controllers/Widget.php)
     * ===================================================================== */

    /**
     * Load the widget settings of a domain. Never registers anything: a domain that
     * is not registered yet answers {"not_registered": true}, and the page then calls
     * registerDomain (once).
     *
     * @param array $req ['url' => domain]
     * @return array     settings | ['not_registered' => true] | ['error' => '...']
     */
    public static function fetchWidgetSettings(array $req): array
    {
        $url = self::normalizeDomain($req['url'] ?? '');

        if (!self::isValidDomain($url)) {
            return ['error' => 'A valid domain is required, for example example.com or localhost.'];
        }

        $data = self::getSettingsData($url);

        if ($data === false) {
            return ['error' => 'Unable to load widget settings. Please try again.'];
        }

        if ($data === null) {
            return ['not_registered' => true];
        }

        return $data;
    }

    /**
     * Register the free widget for a domain (add-user-domain), then wait for its settings.
     * The page calls it only after fetchWidgetSettings answered not_registered, and at
     * most once per website (assets/js/app.js). widget-settings is checked again first,
     * so a website that is already registered is never registered twice, and nothing is
     * registered when the API can't be reached.
     *
     * @param array $req ['url' => domain, 'username' => backend user name, 'email' => backend user email,
     *                    'no_required_eu' => '0' EU (ipapi.co in_eu true) | '1' not EU (anything else)]
     * @return array     settings | ['error' => '...', 'pending' => true] | ['error' => '...']
     */
    public static function registerDomain(array $req): array
    {
        $url = self::normalizeDomain($req['url'] ?? '');

        if (!self::isValidDomain($url)) {
            return ['error' => 'A valid domain is required, for example example.com or localhost.'];
        }

        $data = self::getSettingsData($url);

        // API not reachable: never register a website that may already be registered
        if ($data === false) {
            return ['error' => 'Unable to load widget settings. Please try again.'];
        }

        if ($data === null) {
            $noRequiredEu = ($req['no_required_eu'] ?? '') === '0' ? '0' : '1';
            self::register($url, (string) ($req['username'] ?? ''), (string) ($req['email'] ?? ''), $noRequiredEu);
            $data = self::waitForSettings($url);
        }

        // Registered, but the settings did not appear yet: the page waits instead of registering again
        if ($data === null) {
            return [
                'error'   => 'Your website was registered, but its settings are not ready yet. Please try again in a moment.',
                'pending' => true,
            ];
        }

        return $data;
    }

    /**
     * What the settings page needs from check-website (paid plans), read once per page:
     *   link      automatic dashboard sign-in link: "manage_domain"
     *             (https://ada.skynettechnologies.us/front/autologin/...). Used by the
     *             "Dashboard", "Renew Plan" and "Login to your account" buttons. Empty when
     *             the service sends no such link; the page then keeps the regular sign-in page.
     *   canceled  the plan was explicitly canceled
     *   alt_text  "Alt Text Remediated" as on the Skynet dashboard, from "alt_count":
     *             fixed = total_update_alt_text, total = total_update_alt_text + total_missing_alt_tag.
     *             null when the service sends no alt_count (the page then uses the scanner's value).
     * Nothing else from the answer (for example its API key) is handed to the page.
     * check-website takes about 15 seconds, so an answer is kept for
     * AioaConfig::CHECK_WEBSITE_CACHE seconds.
     *
     * @param array $req ['url' => domain]
     * @return array     ['link' => ..., 'canceled' => bool, 'alt_text' => ratio|null] | ['error' => '...']
     */
    public static function getWebsiteStatus(array $req): array
    {
        $url = self::normalizeDomain($req['url'] ?? '');
        if (!self::isValidDomain($url)) {
            return ['error' => 'A valid domain is required, for example example.com or localhost.'];
        }

        $cacheKey = 'skynettechnologies.allinoneaccessibility.check-website.' . md5($url);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['link'], $cached['canceled']) && array_key_exists('alt_text', $cached)) {
            return $cached;
        }

        $result = self::checkWebsite($url);
        if (!isset($result['error'])) {
            Cache::put($cacheKey, $result, AioaConfig::CHECK_WEBSITE_CACHE);
        }

        return $result;
    }

    /**
     * check-website answer -> ['link' => ..., 'canceled' => bool, 'alt_text' => ratio|null] | ['error' => '...']
     */
    private static function checkWebsite(string $url): array
    {
        $res = self::post(AioaConfig::CHECK_WEBSITE_API, ['domain' => $url]);
        if ($res === null) {
            return ['error' => 'Unable to load the dashboard link right now.'];
        }

        $status = strtolower(trim((string) ($res['plan_status'] ?? '')));
        $canceled = in_array($status, ['canceled', 'cancelled'], true);
        // Only an https link on the Skynet dashboard itself is handed to the page
        $link = trim((string) ($res['manage_domain'] ?? ''));
        $parts = parse_url($link) ?: [];
        $validLink = ($parts['scheme'] ?? '') === 'https'
            && strtolower($parts['host'] ?? '') === parse_url(AioaConfig::DASHBOARD_LOGIN_URL, PHP_URL_HOST)
            && ($parts['port'] ?? 443) === 443
            && !isset($parts['user'])
            && !isset($parts['pass']);

        return [
            'link'     => $validLink ? $link : '',
            'canceled' => $canceled,
            'alt_text' => self::altCount($res['alt_count'] ?? null),
        ];
    }

    /**
     * check-website "alt_count" -> ratio, the same way the Skynet dashboard counts it:
     *   {"total_missing_alt_tag": 2, "total_update_alt_text": 6, ...} -> 6 / 8 (75%)
     * null when alt_count or one of the two counts is missing.
     */
    private static function altCount($counts): ?array
    {
        if (!is_array($counts)
            || !is_numeric($counts['total_update_alt_text'] ?? null)
            || !is_numeric($counts['total_missing_alt_tag'] ?? null)) {
            return null;
        }

        $updated = max(0, (int) $counts['total_update_alt_text']);
        $missing = max(0, (int) $counts['total_missing_alt_tag']);

        return self::ratio($updated, $updated + $missing);
    }

    /**
     * Accessibility Score tab: the scan results of a domain, trimmed to what the score card shows.
     *
     * No finished results yet (the page shows "Scanning in progress"):
     *   not scanned yet  {"Data": [], "status": 404, "msg": "Domain details not found or package information is unavailable."}
     *   scan running     {"Data": {...partial...}, "status": 201, "msg": "Domain scan is currently in progress. ..."}
     *                    The partial Data has a running score but no summary, page counts or last scan.
     *
     * Expired plan: only ['expired' => true, 'end_date' => '...'], so no violation data reaches the page.
     *
     * @param array $req ['url' => domain]
     * @return array     score summary | ['expired' => true, 'end_date' => '...'] |
     *                   ['no_scan' => true, 'in_progress' => bool, 'message' => '...'] | ['error' => '...']
     */
    public static function getScanDetails(array $req): array
    {
        $url = self::normalizeDomain($req['url'] ?? '');
        if (!self::isValidDomain($url)) {
            return ['error' => 'Enter a valid domain, for example example.com or localhost'];
        }

        $plan = self::scanPlan($url);
        if ($plan === false) {
            return ['error' => 'Unable to load the accessibility score right now. Please try again.'];
        }
        if ($plan !== null && $plan['expired']) {
            return ['expired' => true, 'end_date' => $plan['end_date']];
        }

        $res = self::post(AioaConfig::SCAN_API, ['lang_code' => AioaConfig::SCAN_LANG, 'website' => base64_encode($url)]);
        if ($res === null) {
            return ['error' => 'Unable to load the accessibility score right now. Please try again.'];
        }

        $data = $res['Data'] ?? null;
        $inProgress = (int) ($res['status'] ?? 0) === 201;
        if ($inProgress || empty($data) || !is_array($data)) {
            return ['no_scan' => true, 'in_progress' => $inProgress, 'message' => (string) ($res['msg'] ?? '')];
        }

        return self::scoreSummary($data);
    }

    /**
     * Save the widget settings of a domain (widget-setting-update-platform).
     * Only the known fields are sent; links must be http(s), everything else is plain text.
     */
    public static function saveWidgetSettings(string $domain, array $input): bool
    {
        $settings = ['u' => $domain];
        foreach (array_merge(self::SAVE_FIELDS, self::MOBILE_FIELDS) as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $settings[$field] = in_array($field, self::LINK_FIELDS, true)
                    ? self::sanitizeLink($input[$field])
                    : self::sanitizeText($input[$field]);
            }
        }

        $response = self::request(AioaConfig::API_BASE . 'widget-setting-update-platform', $settings);
        return $response !== null && $response->successful();
    }

    /* =======================================================================
     * Internal
     * ===================================================================== */

    /**
     * Register the free widget for a domain (add-user-domain).
     *   name            the backend user's name, or the website when there is none
     *   email           the backend user's email, or no-reply@<website> (without "www.") when there is none
     *   no_required_eu  '0' the admin is in the EU, '1' not in the EU (ipapi.co in_eu, checked by the browser)
     */
    private static function register(string $url, string $name, string $email, string $noRequiredEu): ?array
    {
        $name = trim($name);
        $email = trim($email);
        $now = new DateTime('now', new DateTimeZone('UTC'));

        $postFields = [
            'name'            => $name !== '' ? $name : $url,
            'email'           => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'no-reply@' . preg_replace('/^www\./', '', $url),
            'company_name'    => '',
            'website'         => base64_encode($url),
            'package_type'    => 'free-widget',
            'start_date'      => $now->format('Y-m-d\TH:i:sO'),
            'end_date'        => '',
            'price'           => '',
            'discount_price'  => '0',
            'platform'        => AioaConfig::PLATFORM,
            'api_key'         => '',
            'is_trial_period' => '',
            'is_free_widget'  => '1',
            'no_required_eu'  => $noRequiredEu,
            'bill_address'    => '',
            'country'         => '',
            'state'           => '',
            'city'            => '',
            'post_code'       => '',
            'transaction_id'  => '',
            'subscr_id'       => '',
            'payment_source'  => '',
        ];

        return self::post(AioaConfig::API_BASE . 'add-user-domain', $postFields);
    }

    /**
     * Settings of a registered domain, null when the domain is not registered,
     * or false when the API could not be reached or did not answer with JSON.
     *
     * @return array|false|null
     */
    private static function getSettingsData(string $url)
    {
        $response = self::request(AioaConfig::API_BASE . 'widget-settings', ['website_url' => $url]);
        $res = $response !== null ? json_decode($response->body(), true) : null;

        // Only a successful answer with an empty "Data" means "not registered". Anything else
        // (no answer, an error status, an outage page) is "unavailable", so a website is never
        // registered again while Skynet has a problem.
        if ($response === null || !$response->successful() || !is_array($res) || !array_key_exists('Data', $res)) {
            return false;
        }
        if (empty($res['Data']) || !is_array($res['Data'])) {
            return null;
        }
        return self::withMobileFields($url, $res['Data']);
    }

    /**
     * Add the widget position for mobile (Paid Features) to the settings of a paid plan.
     * widget-settings leaves these fields out; the widget's own settings endpoint
     * (AioaConfig::WIDGET_SETTINGS_API) returns them. Fields widget-settings already sent win.
     * When the call fails the settings are returned as they are and the page uses its defaults.
     */
    private static function withMobileFields(string $url, array $data): array
    {
        // Same rule as the page: anything but is_free_widget = 1 is a paid plan
        if ((int) ($data['is_free_widget'] ?? 0) === 1) {
            return $data;
        }

        $res = self::post(AioaConfig::WIDGET_SETTINGS_API, ['website_url' => $url]);
        $widget = $res['Data'] ?? null;
        if (!is_array($widget)) {
            return $data;
        }

        foreach (self::MOBILE_FIELDS as $field) {
            if (!array_key_exists($field, $data) && array_key_exists($field, $widget)) {
                $data[$field] = $widget[$field];
            }
        }
        return $data;
    }

    /**
     * Poll for the settings of a domain that was just registered (the API needs a moment to sync).
     */
    private static function waitForSettings(string $url, int $attempts = 3): ?array
    {
        for ($i = 0; $i < $attempts; $i++) {
            sleep(1);
            $data = self::getSettingsData($url);
            if (is_array($data)) {
                return $data;
            }
        }
        return null;
    }

    /**
     * Plan of the website's scan results (get-scan-detail):
     *   ['expired' => bool, 'end_date' => 'YYYY-MM-DD HH:MM:SS' or '']
     * The plan is expired when "is_expired" is 1 or its end date is before today (the rule of
     * the SkynetAccessibility Scanner plugins). null when the scanner has no plan for the
     * website, false when it can't be reached.
     *
     * @return array|false|null
     */
    private static function scanPlan(string $url)
    {
        $res = self::post(AioaConfig::SCAN_PLAN_API, ['website' => base64_encode($url)]);
        if ($res === null) {
            return false;
        }

        $plan = $res['data'][0] ?? null;
        if (!is_array($plan)) {
            return null;
        }

        $endDate = trim((string) ($plan['end_date'] ?? ''));
        $ended = $endDate !== '' && substr($endDate, 0, 10) < gmdate('Y-m-d');

        return [
            'expired'  => (int) ($plan['is_expired'] ?? 0) === 1 || $ended,
            'end_date' => $endDate,
        ];
    }

    /**
     * Score card values from the scanner's "Data":
     *   score       success_percentage (at most AioaConfig::SCORE_MAX), labeled with AioaConfig::SCORE_LEVELS
     *   violations  fixed / total violations (summary)
     *   alt_text    fixed / total of the images without alt text (AioaConfig::ALT_TEXT_CHECKS).
     *               The page shows check-website's alt_count instead when it has one
     *               (getWebsiteStatus); this value is the fallback.
     *   pages       scanned / selected pages
     * A check's total is its fixed plus its still open (total_error) violations.
     */
    private static function scoreSummary(array $data): array
    {
        $score = max(0, min(AioaConfig::SCORE_MAX, (int) round((float) ($data['success_percentage'] ?? 0))));

        $levels = AioaConfig::SCORE_LEVELS;
        $level = $levels[count($levels) - 1];
        foreach ($levels as $candidate) {
            if ($score >= $candidate[0]) {
                $level = $candidate;
                break;
            }
        }

        // Every check: fixed by the widget, or still waiting for a manual fix
        $groups = $data['acessibility_voilation'] ?? []; // API spelling
        $checks = array_merge($groups['voilation_remediated'] ?? [], $groups['require_manual_action'] ?? []);

        $fixed = 0;
        $total = 0;
        $altFixed = 0;
        $altTotal = 0;
        foreach ($checks as $check) {
            $checkFixed = (int) ($check['total_fixed'] ?? 0);
            $checkTotal = $checkFixed + (int) ($check['total_error'] ?? 0);
            $fixed += $checkFixed;
            $total += $checkTotal;
            if (in_array((string) ($check['language_key'] ?? ''), AioaConfig::ALT_TEXT_CHECKS, true)) {
                $altFixed += $checkFixed;
                $altTotal += $checkTotal;
            }
        }

        // The summary wins when the API sends it
        if (isset($data['summary']['total_violations'], $data['summary']['total_fixed'])) {
            $fixed = (int) $data['summary']['total_fixed'];
            $total = (int) $data['summary']['total_violations'];
        }

        $reportUrl = (string) ($data['pdf_report_url'] ?? '');

        return [
            'domain'     => (string) ($data['domain'] ?? ''),
            'score'      => $score,
            'level'      => $level[1],
            'status'     => $level[2],
            'violations' => self::ratio($fixed, $total),
            'alt_text'   => self::ratio($altFixed, $altTotal),
            'pages'      => [
                'scanned' => (int) ($data['total_scan_pages'] ?? 0),
                'total'   => (int) ($data['total_selected_pages'] ?? $data['total_pages'] ?? 0),
            ],
            'last_scan'  => (string) ($data['last_scan'] ?? ''),
            'report_url' => preg_match('#^https://#i', $reportUrl) ? $reportUrl : '',
        ];
    }

    /**
     * ['fixed' => 38, 'total' => 44, 'percentage' => 86.36]
     */
    private static function ratio(int $fixed, int $total): array
    {
        return [
            'fixed'      => $fixed,
            'total'      => $total,
            'percentage' => $total > 0 ? round($fixed / $total * 100, 2) : 0,
        ];
    }

    /**
     * Plain text: no tags, no line breaks, trimmed (like WordPress sanitize_text_field).
     */
    private static function sanitizeText(string $value): string
    {
        $value = strip_tags($value);
        $value = preg_replace('/[\r\n\t\0]+/', ' ', $value);
        return trim(preg_replace('/ {2,}/', ' ', $value));
    }

    /**
     * An http(s) link, or '' for anything else.
     */
    private static function sanitizeLink(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) && filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
    }

    /**
     * POST form fields to a URL and decode the JSON answer.
     *
     * @return array|null Decoded JSON response (also for 4xx answers with a JSON body), or null on a network / JSON error
     */
    private static function post(string $url, array $fields): ?array
    {
        $response = self::request($url, $fields);
        if ($response === null) {
            return null;
        }
        $decoded = json_decode($response->body(), true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function request(string $url, array $fields): ?Response
    {
        try {
            return Http::asForm()
                ->withUserAgent(AioaConfig::USER_AGENT)
                ->accept('application/json')
                ->timeout(AioaConfig::HTTP_TIMEOUT)
                ->withoutRedirecting()
                ->post($url, $fields);
        } catch (Throwable $e) {
            return null; // network error or timeout
        }
    }
}
