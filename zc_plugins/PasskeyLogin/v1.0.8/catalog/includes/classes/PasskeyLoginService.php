<?php
/**
 * Module: PasskeyLogin
 *
 * @requires    Zen Cart 2.1.0 or later, PHP 8.0+ with OpenSSL
 * @author      Marcopolo
 * @copyright   2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     1.0.8
 * @updated     12-26-2026
 * @github      https://github.com/CcMarc/PasskeyLogin
 */
// Shared service layer used by the observer, the passkey_settings page,
// and the admin console. Wraps the vendored lbuchs/WebAuthn library.
//
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!function_exists('pkl_is_available')) {
    /**
     * True when the plugin is installed, enabled, and its tables exist.
     * Safe to call from templates: guarded for the plugin-removed case.
     */
    function pkl_is_available(): bool
    {
        if (!class_exists('PasskeyLoginService')) return false;
        return PasskeyLoginService::enabled();
    }
}

class PasskeyLoginService
{
    // Endings that everybody can register a name under, as in example.co.uk:
    // the first part, and the countries that have it. Browsers refuse a passkey
    // for them. From publicsuffix.org, the list that browsers use, as of
    // December 2026. Rarer endings are not here: the admin console asks the
    // browser about those.
    protected const SHARED_ENDINGS = [
        'ac' => 'ae at bd be bw ci ck cn cr cy eg er fj fk gn id il im in ir jm jp ke kr lk ls ma me ml mm mu mw '
            . 'mz ni np nz pa pg pk pr rs ru rw se sz th tz ug uk vn za zm zw',
        'co' => 'ae ag am ao at az bb bd bi bj bn bw bz ca ci ck cl cm cr cv cz de dk dm er fk fo gg gl gy hu id '
            . 'il im in io ir it je jm jp ke kr lc ls ma me mg mm mu mw mz na ni nl no np nz om pg pl pn ro rs '
            . 'rw ss st sz th tj tm tt tz ua ug uk us uz ve vi za zm zw',
        'com' => 'ac af ag ai al am ar au aw az ba bb bd bh bi bj bm bn bo br bs bt by bz ci ck cm cn co cu cv cw '
            . 'cy de dm do dz ec ee eg er es et fj fk fm fo fr ge gh gi gl gn gp gr gt gu gy hk hn hr ht im in '
            . 'io iq jm jo kg kh ki km kp kw ky kz la lb lc lk lr lv ly mg mk ml mm mo ms mt mu mv mw mx my na '
            . 'nf ng ni np nr om pa pe pf pg ph pk pl pr ps pt py qa re ro ru sa sb sc sd se sg sh sl sn so ss '
            . 'st sv sy tj tm tn to tr tt tw ua ug uy uz vc ve vi vn vu ws ye zm',
        'edu' => 'ac af al ao ar au az ba bb bd bh bi bj bm bn bo br bs bt bz ci ck cn co cu cv cw dm do dz ec ee '
            . 'eg er es et fj fk fm gd ge gh gi gl gn gp gr gt gu gy hk hn ht in io iq it jm jo kg kh ki km kn '
            . 'kp kw ky kz la lb lc lk lr ls lv ly me mg mk ml mm mn mo ms mt mv mw mx my mz ng ni np nr om pa '
            . 'pe pf pg ph pk pl pn pr ps pt py qa rs ru sa sb sc sd sg sl sn so ss st sv sy tj tm to tr tt tw '
            . 'ua ug uy vc ve vg vn vu ws ye za zm',
        'go' => 'ci ck cr er fk id it jm jp ke kr mm np pg th tj tz ug',
        'gov' => 'ac ae af al ao ar as au az ba bb bd bf bh bm bn br bs bt bw by bz cd ck cl cm cn co cx cy cz de '
            . 'dm do dz ec ee eg er et fj fk gd ge gh gi gn gr gu gy hk ie il in io iq ir it jm jo kg kh ki km '
            . 'kn kp kw kz la lb lc lk lr ls lt lv ly ma me mg mk ml mm mn mo mr ms mu mv mw my mz na ng nl np '
            . 'nr om pg ph pk pl pn pr ps pt pw py qa rs ru rw sa sb sc sd sg sh sl so ss sx sy tj tl tm tn to '
            . 'tr tt tw ua ug uk vc ve vn ws ye za zm zw',
        'ltd' => 'ck cy er fk gi hk jm lk mm ng np pg ua uk',
        'me' => 'bw ck eg er fk in it jm ke kr mm np pg so ss tz uk us',
        'ne' => 'ck er fk jm jp ke kr mm np pg tz ug us',
        'net' => 'ac ae af ag ai al am ar au az ba bb bd bh bj bm bn bo br bs bt bw bz ci ck cm cn co cu cv cw cy '
            . 'dm do dz ec eg er et fj fk fm ge gg gh gl gn gp gr gt gu gy hk hn ht id il im in io iq ir je jm '
            . 'jo kg kh ki kn kw ky kz la lb lc lk lr ls lv ly ma me mk ml mm mo ms mt mu mv mw mx my mz na nf '
            . 'ng ni np nr nz om pa pe pg ph pk pl pn pr ps pt py qa ru rw sa sb sc sd sg sh sl so ss st sy th '
            . 'tj tm tn to tr tt tw ua uk uy uz vc ve vi vn vu ws ye za zm',
        'or' => 'at bi ci ck cr er fk id it jm jp ke kr mm mu np pg th tz ug us',
        'org' => 'ac ae af ag ai al am ao ar au az ba bb bd bh bi bj bm bn bo br bs bt bw bz ci ck cn co cu cv cw '
            . 'cy dm do dz ec ee eg er es et fj fk fm ge gg gh gi gl gn gp gr gt gu gy hk hn ht hu il im in io '
            . 'iq ir je jm jo kg kh ki km kn kp kw ky kz la lb lc lk lr ls lv ly ma me mg mk ml mm mn mo ms mt '
            . 'mu mv mw mx my mz na ng ni np nr nz om pa pe pf pg ph pk pl pn pr ps pt py qa ro rs ru rw sa sb '
            . 'sc sd se sg sh sk sl sn so ss st sv sy sz tj tm tn to tr tt tw ua ug uk uy uz vc ve vi vn vu ws '
            . 'ye yt za zm zw',
        'plc' => 'ck er fk jm ly mm ng np pg uk',
    ];

    // How long a challenge is accepted. The login page asks for a new one after
    // four minutes, so a sign-in that starts just before still has time.
    protected const CHALLENGE_SECONDS = 600;

    protected static $libLoaded = false;
    protected static $tablesChecked = null;

    /* ------------------------------------------------------------------ */
    /* Availability                                                        */
    /* ------------------------------------------------------------------ */

    public static function enabled(): bool
    {
        if (!defined('PKL_ENABLED') || PKL_ENABLED !== 'true') return false;
        return self::tablesExist();
    }

    public static function tablesExist(): bool
    {
        global $db;
        if (self::$tablesChecked !== null) return self::$tablesChecked;
        if (!isset($db)
            || !defined('TABLE_PASSKEY_CREDENTIALS')
            || !defined('TABLE_PASSKEY_OPTOUT')
            || !defined('TABLE_PASSKEY_AUDIT')
            || !defined('TABLE_PASSKEY_CHALLENGES')) {
            return (self::$tablesChecked = false);
        }
        foreach ([TABLE_PASSKEY_CREDENTIALS, TABLE_PASSKEY_OPTOUT, TABLE_PASSKEY_AUDIT, TABLE_PASSKEY_CHALLENGES] as $table) {
            $r = $db->Execute("SHOW TABLES LIKE '" . zen_db_input($table) . "'");
            if ($r->RecordCount() <= 0) return (self::$tablesChecked = false);
        }
        return (self::$tablesChecked = true);
    }

    /* ------------------------------------------------------------------ */
    /* WebAuthn library                                                    */
    /* ------------------------------------------------------------------ */

    protected static function loadLib(): void
    {
        if (self::$libLoaded) return;
        $base = defined('PKL_PLUGIN_DIR') ? PKL_PLUGIN_DIR : dirname(__DIR__, 2);
        $src = $base . '/lib/WebAuthn/src/';
        spl_autoload_register(function ($class) use ($src) {
            $prefix = 'lbuchs\\WebAuthn\\';
            if (strpos($class, $prefix) !== 0) return;
            $rel = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            $file = $src . $rel;
            if (is_file($file)) require_once $file;
        });
        self::$libLoaded = true;
    }

    /**
     * Build a WebAuthn instance. Formats locked to 'none': the library then
     * requests attestation 'none' from the browser, which is the standard
     * for retail sites and avoids any authenticator fingerprinting.
     */
    public static function webAuthn(): \lbuchs\WebAuthn\WebAuthn
    {
        self::loadLib();
        $rpName = (defined('PKL_RP_NAME') && PKL_RP_NAME !== '') ? PKL_RP_NAME : (defined('STORE_NAME') ? STORE_NAME : 'Store');
        return new \lbuchs\WebAuthn\WebAuthn(self::plainText($rpName), self::rpId(), ['none']);
    }

    /**
     * Relying Party ID. Config override first; otherwise the store's host
     * name without its first label when it has three or more, so that
     * www.example.com and alpha.example.com both become example.com. A store
     * at example.co.uk keeps all three.
     */
    public static function rpId(): string
    {
        $own = defined('PKL_RP_ID') ? self::hostOf((string)PKL_RP_ID) : '';
        if ($own !== '') return $own;

        $host = self::storeHost();
        if ($host === '') return 'localhost';
        if (substr_count($host, '.') < 2) return $host;
        $parent = substr($host, strpos($host, '.') + 1);
        return self::isSharedEnding($parent) ? $host : $parent;
    }

    protected static function isSharedEnding(string $domain): bool
    {
        [$name, $country] = array_pad(explode('.', $domain, 2), 2, '');
        return in_array($country, explode(' ', self::SHARED_ENDINGS[$name] ?? '-'), true);
    }

    /** The storefront's host name. In the admin, HTTP_SERVER is the admin's own address. */
    public static function storeHost(): string
    {
        $inAdmin = (IS_ADMIN_FLAG === true && defined('HTTP_CATALOG_SERVER'));
        return self::hostOf((string)($inAdmin ? HTTP_CATALOG_SERVER : HTTP_SERVER));
    }

    /**
     * True when browsers are certain to refuse the Relying Party ID. It has to
     * be the store's own host name or a domain above it, and not an ending
     * such as co.uk.
     */
    public static function rpIdRefused(): bool
    {
        $rpId = self::rpId();
        $host = self::storeHost();
        if ($rpId === $host) return false;
        return substr($host, -strlen($rpId) - 1) !== '.' . $rpId || self::isSharedEnding($rpId);
    }

    /**
     * Host names a passkey ceremony is accepted from: the store's own
     * address with and without www, a Relying Party ID the store owner set,
     * and the addresses listed in PKL_ALLOWED_HOSTS. The RP ID alone is not
     * enough, because it also covers every other subdomain of the domain.
     */
    public static function allowedHosts(): array
    {
        $hosts = [];
        foreach (['HTTP_SERVER', 'HTTPS_SERVER'] as $constant) {
            $host = defined($constant) ? self::hostOf((string)constant($constant)) : '';
            if ($host === '') continue;
            $hosts[] = $host;
            $hosts[] = (strpos($host, 'www.') === 0) ? substr($host, 4) : 'www.' . $host;
        }
        if (defined('PKL_RP_ID') && trim((string)PKL_RP_ID) !== '') {
            $hosts[] = self::hostOf(self::rpId());
        }
        if (defined('PKL_ALLOWED_HOSTS')) {
            foreach (preg_split('/[\s,;]+/', (string)PKL_ALLOWED_HOSTS, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
                $hosts[] = self::hostOf($entry);
            }
        }
        return array_values(array_unique(array_filter($hosts, 'strlen')));
    }

    protected static function hostOf(string $address): string
    {
        $address = trim($address);
        if ($address === '') return '';
        if (strpos($address, '://') === false) $address = 'https://' . $address;
        $host = parse_url($address, PHP_URL_HOST);
        return is_string($host) ? strtolower(rtrim($host, '.')) : '';
    }

    /** True when the browser ran the ceremony on one of the store's own addresses. */
    public static function originAllowed(string $clientDataJson): bool
    {
        $client = json_decode($clientDataJson, true);
        $origin = (is_array($client) && isset($client['origin']) && is_string($client['origin'])) ? $client['origin'] : '';
        $host = (strpos($origin, '://') !== false) ? self::hostOf($origin) : '';
        if ($host !== '' && in_array($host, self::allowedHosts(), true)) return true;
        self::debug(['event' => 'origin_not_allowed', 'host' => substr($host, 0, 255)]);
        return false;
    }

    /* ------------------------------------------------------------------ */
    /* Guest guards (OPC single shared guest account model)                */
    /* ------------------------------------------------------------------ */

    public static function guestCustomerId(): int
    {
        return defined('CHECKOUT_ONE_GUEST_CUSTOMER_ID') ? (int)CHECKOUT_ONE_GUEST_CUSTOMER_ID : -1;
    }

    /** True when the current session is an OPC guest checkout session. */
    public static function isGuestSession(): bool
    {
        if (!empty($_SESSION['is_guest_checkout'])) return true;
        $cid = (int)($_SESSION['customer_id'] ?? 0);
        if ($cid <= 0) return false;
        return self::isGuestCustomerId($cid);
    }

    /** True when the given customers_id is the shared OPC guest account. */
    public static function isGuestCustomerId(int $customersId): bool
    {
        if ($customersId <= 0) return true;
        $guestId = self::guestCustomerId();
        return ($guestId > 0 && $customersId === $guestId);
    }

    /** Logged in as a real (non guest) customer. */
    public static function isRealCustomerSession(): bool
    {
        $cid = (int)($_SESSION['customer_id'] ?? 0);
        return ($cid > 0 && !self::isGuestSession());
    }

    /* ------------------------------------------------------------------ */
    /* Challenges (DATABASE backed, single use, short lived)               */
    /* ------------------------------------------------------------------ */
    // Challenges deliberately do NOT live in the session: Zen Cart's
    // database session handler is last-write-wins with no locking, so any
    // overlapping request (tracker beacons, a second tab) can rewrite the
    // session from a stale snapshot and silently erase a stashed challenge
    // between the options call and the verify call. That exact race broke
    // registration on a live store. Rows in passkey_challenges are keyed
    // by session id and purpose, capped at five per pair, expire after
    // ten minutes, and single use is enforced atomically by the DELETE
    // of the matched row.

    protected static function sessionKey(): string
    {
        $sid = session_id();
        if (!is_string($sid) || $sid === '') $sid = 'nosession';
        return substr($sid, 0, 128);
    }

    public static function stashChallenge(string $purpose, $challenge): void
    {
        global $db;
        $sid = self::sessionKey();
        $purpose = substr(preg_replace('/[^a-z]/', '', $purpose), 0, 10);

        self::prune();

        // Expire old rows for this session/purpose, then cap the list at
        // five so normal multi-tab use works without unbounded growth.
        $db->Execute("DELETE FROM " . TABLE_PASSKEY_CHALLENGES . "
                      WHERE session_id = '" . zen_db_input($sid) . "'
                      AND purpose = '" . zen_db_input($purpose) . "'
                      AND date_added < DATE_SUB(now(), INTERVAL " . self::CHALLENGE_SECONDS . " SECOND)");
        $r = $db->Execute("SELECT challenge_id FROM " . TABLE_PASSKEY_CHALLENGES . "
                           WHERE session_id = '" . zen_db_input($sid) . "'
                           AND purpose = '" . zen_db_input($purpose) . "'
                           ORDER BY challenge_id ASC");
        $ids = [];
        while (!$r->EOF) { $ids[] = (int)$r->fields['challenge_id']; $r->MoveNext(); }
        while (count($ids) >= 5) {
            $oldest = array_shift($ids);
            $db->Execute("DELETE FROM " . TABLE_PASSKEY_CHALLENGES . " WHERE challenge_id = " . (int)$oldest);
        }

        $db->Execute("INSERT INTO " . TABLE_PASSKEY_CHALLENGES . "
                      (session_id, purpose, challenge_hex, date_added)
                      VALUES ('" . zen_db_input($sid) . "',
                              '" . zen_db_input($purpose) . "',
                              '" . zen_db_input(bin2hex($challenge->getBinaryString())) . "', now())");
    }

    /**
     * Removes challenges older than an hour and activity older than 90 days,
     * for all sessions. Both deletes use a key on date_added, and the limit
     * keeps any single request short.
     */
    public static function prune(): void
    {
        global $db;
        $db->Execute("DELETE FROM " . TABLE_PASSKEY_CHALLENGES . "
                      WHERE date_added < DATE_SUB(now(), INTERVAL 1 HOUR) LIMIT 500");
        $db->Execute("DELETE FROM " . TABLE_PASSKEY_AUDIT . "
                      WHERE date_added < DATE_SUB(now(), INTERVAL 90 DAY) LIMIT 500");
    }

    /**
     * Returns one matching binary challenge and deletes only that row.
     * When clientDataJSON is supplied its embedded WebAuthn challenge
     * selects the correct outstanding ceremony, allowing multiple tabs.
     * Single use is atomic: the row DELETE decides the winner if two
     * requests race for the same challenge.
     */
    public static function takeChallenge(string $purpose, string $clientDataJson = ''): ?string
    {
        global $db;
        $sid = self::sessionKey();
        $purpose = substr(preg_replace('/[^a-z]/', '', $purpose), 0, 10);

        $wanted = null;
        if ($clientDataJson !== '') {
            $client = json_decode($clientDataJson, true);
            if (!is_array($client) || !isset($client['challenge']) || !is_string($client['challenge'])) {
                self::debug(['event' => 'challenge_clientdata_bad', 'purpose' => $purpose,
                    'json_ok' => is_array($client) ? 1 : 0,
                    'keys' => is_array($client) ? implode(',', array_slice(array_keys($client), 0, 8)) : '']);
                return null;
            }
            $wanted = self::b64urlDecode($client['challenge']);
            if ($wanted === '') {
                self::debug(['event' => 'challenge_decode_empty', 'purpose' => $purpose,
                    'len' => strlen($client['challenge'])]);
                return null;
            }
        }

        $r = $db->Execute("SELECT challenge_id, challenge_hex, date_added FROM " . TABLE_PASSKEY_CHALLENGES . "
                           WHERE session_id = '" . zen_db_input($sid) . "'
                           AND purpose = '" . zen_db_input($purpose) . "'
                           AND date_added > DATE_SUB(now(), INTERVAL " . self::CHALLENGE_SECONDS . " SECOND)
                           ORDER BY challenge_id ASC");
        $rows = [];
        while (!$r->EOF) { $rows[] = $r->fields; $r->MoveNext(); }

        if ($rows === []) {
            self::debug(['event' => 'challenge_none', 'purpose' => $purpose]);
            return null;
        }

        foreach ($rows as $row) {
            $bin = @hex2bin((string)$row['challenge_hex']);
            if ($bin === false || $bin === '') continue;
            if ($wanted !== null && !hash_equals($bin, $wanted)) continue;
            $db->Execute("DELETE FROM " . TABLE_PASSKEY_CHALLENGES . "
                          WHERE challenge_id = " . (int)$row['challenge_id'] . " LIMIT 1");
            if ((int)$db->affectedRows() > 0) {
                return $bin;
            }
            // Another request consumed this row first; keep looking.
        }

        self::debug(['event' => 'challenge_no_match', 'purpose' => $purpose,
            'outstanding' => count($rows),
            'wanted_len' => ($wanted === null ? -1 : strlen($wanted))]);
        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Credential storage                                                  */
    /* ------------------------------------------------------------------ */

    public static function credentialsForCustomer(int $customersId): array
    {
        global $db;
        $rows = [];
        $r = $db->Execute("SELECT passkey_id, credential_id, device_label, transports, sign_count, date_added, last_used
                           FROM " . TABLE_PASSKEY_CREDENTIALS . "
                           WHERE customers_id = " . (int)$customersId . "
                           ORDER BY date_added ASC");
        while (!$r->EOF) {
            $rows[] = $r->fields;
            $r->MoveNext();
        }
        return $rows;
    }

    public static function countForCustomer(int $customersId): int
    {
        global $db;
        $r = $db->ExecuteNoCache("SELECT COUNT(*) AS cnt FROM " . TABLE_PASSKEY_CREDENTIALS . "
                           WHERE customers_id = " . (int)$customersId);
        return (int)$r->fields['cnt'];
    }

    public static function maxKeysPerCustomer(): int
    {
        $v = defined('PKL_MAX_KEYS_PER_CUSTOMER') ? (int)PKL_MAX_KEYS_PER_CUSTOMER : 5;
        return ($v > 0) ? $v : 5;
    }

    public static function findByCredentialId(string $credentialIdB64url): ?array
    {
        global $db;
        if ($credentialIdB64url === '' || strlen($credentialIdB64url) > 1364) return null;
        $r = $db->Execute("SELECT * FROM " . TABLE_PASSKEY_CREDENTIALS . "
                           WHERE credential_id = '" . zen_db_input($credentialIdB64url) . "'
                           LIMIT 1");
        return $r->EOF ? null : $r->fields;
    }

    public static function insertCredential(int $customersId, string $credentialIdB64url, string $publicKeyPem, int $signCount, string $transports, string $label): bool
    {
        global $db;
        if (self::isGuestCustomerId($customersId) || $credentialIdB64url === '' || strlen($credentialIdB64url) > 1364) {
            self::debug(['event' => 'insert_precheck_fail', 'customers_id' => $customersId,
                'cred_len' => strlen($credentialIdB64url)]);
            return false;
        }

        // Serialize registrations for one customer so the configured maximum
        // remains a hard limit even when two authenticated sessions register
        // passkeys at the same time. A named lock, because a row lock does
        // nothing on stores whose customers table is MyISAM.
        $lockName = "'pkl_" . md5(DB_DATABASE . DB_PREFIX) . '_' . (int)$customersId . "'";
        $lock = $db->ExecuteNoCache("SELECT GET_LOCK(" . $lockName . ", 5) AS locked");
        if ((int)$lock->fields['locked'] !== 1) {
            self::debug(['event' => 'insert_lock_timeout', 'customers_id' => $customersId]);
            return false;
        }
        try {
            return self::storeCredential($customersId, $credentialIdB64url, $publicKeyPem, $signCount, $transports, $label);
        } finally {
            $db->ExecuteNoCache("SELECT RELEASE_LOCK(" . $lockName . ") AS released");
        }
    }

    protected static function storeCredential(int $customersId, string $credentialIdB64url, string $publicKeyPem, int $signCount, string $transports, string $label): bool
    {
        global $db;
        $db->Execute('START TRANSACTION');
        $customer = $db->Execute("SELECT customers_id FROM " . TABLE_CUSTOMERS . "
                                  WHERE customers_id = " . (int)$customersId);
        if ($customer->EOF) {
            $db->Execute('ROLLBACK');
            self::debug(['event' => 'insert_no_customer_row', 'customers_id' => $customersId]);
            return false;
        }
        if (self::countForCustomer($customersId) >= self::maxKeysPerCustomer()) {
            $db->Execute('ROLLBACK');
            self::debug(['event' => 'insert_max_reached', 'customers_id' => $customersId]);
            return false;
        }
        if (self::findByCredentialId($credentialIdB64url) !== null) {
            $db->Execute('ROLLBACK');
            self::debug(['event' => 'insert_duplicate', 'customers_id' => $customersId]);
            return false;
        }

        $db->Execute("INSERT IGNORE INTO " . TABLE_PASSKEY_CREDENTIALS . "
                      (customers_id, credential_id, public_key, sign_count, transports, device_label, date_added, last_used)
                      VALUES (" . (int)$customersId . ",
                              '" . zen_db_input($credentialIdB64url) . "',
                              '" . zen_db_input($publicKeyPem) . "',
                              " . max(0, (int)$signCount) . ",
                              '" . zen_db_input(substr($transports, 0, 120)) . "',
                              '" . zen_db_input(self::clipLabel($label)) . "',
                              now(), NULL)");
        // Confirm the insert via affectedRows, NEVER via a repeated SELECT:
        // Zen Cart's QueryCache memoizes SELECT results per request by the
        // exact SQL string and is blind to writes, so re-running the same
        // findByCredentialId query here returns the stale pre-insert empty
        // result and reports the row missing. That stale read made this
        // method roll back its own successful insert and broke every
        // registration on a live store. affectedRows is authoritative for the
        // INSERT and does not touch the cache. INSERT IGNORE affecting zero
        // rows can only mean a concurrent duplicate won the unique index.
        if ((int)$db->affectedRows() < 1) {
            $db->Execute('ROLLBACK');
            self::debug(['event' => 'insert_ignored', 'customers_id' => $customersId]);
            return false;
        }
        $db->Execute('COMMIT');
        return true;
    }

    public static function deleteCredential(int $passkeyId, int $customersId): bool
    {
        global $db;
        if ($passkeyId <= 0 || $customersId <= 0) return false;
        $db->Execute("DELETE FROM " . TABLE_PASSKEY_CREDENTIALS . "
                      WHERE passkey_id = " . (int)$passkeyId . "
                      AND customers_id = " . (int)$customersId . "
                      LIMIT 1");
        return ((int)$db->affectedRows() > 0);
    }

    /**
     * Fits a passkey name to its column, which holds 80 characters, not
     * bytes. Text the database would refuse is replaced or left out.
     */
    public static function clipLabel(string $label): string
    {
        $charset = (defined('CHARSET') && stripos((string)CHARSET, 'iso-8859') === 0) ? 'ISO-8859-1' : 'UTF-8';
        if ($charset === 'UTF-8') {
            $label = mb_scrub($label, 'UTF-8');
            if (defined('DB_CHARSET') && strtolower((string)DB_CHARSET) !== 'utf8mb4') {
                $label = (string)preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $label);
            }
        }
        return trim(mb_substr(trim($label), 0, 80, $charset));
    }

    public static function renameCredential(int $passkeyId, int $customersId, string $label): void
    {
        global $db;
        $label = self::clipLabel($label);
        if ($label === '') return;
        $db->Execute("UPDATE " . TABLE_PASSKEY_CREDENTIALS . "
                      SET device_label = '" . zen_db_input($label) . "'
                      WHERE passkey_id = " . (int)$passkeyId . "
                      AND customers_id = " . (int)$customersId . "
                      LIMIT 1");
    }

    /**
     * Signature counter handling. Many passkey providers (iCloud Keychain
     * among them) always report 0, so the clone check only applies when the
     * stored counter has actually been increasing. Returns false when the
     * assertion must be rejected as a possible cloned authenticator.
     */
    public static function updateSignCount(array $credRow, int $newCount): bool
    {
        global $db;
        $passkeyId = (int)($credRow['passkey_id'] ?? 0);
        $customersId = (int)($credRow['customers_id'] ?? 0);
        if ($passkeyId <= 0 || $customersId <= 0) return false;
        $newCount = max(0, $newCount);

        // Lock and re-read the current counter so concurrent assertions can
        // never move the persisted counter backwards.
        $db->Execute('START TRANSACTION');
        $current = $db->Execute("SELECT sign_count FROM " . TABLE_PASSKEY_CREDENTIALS . "
                                 WHERE passkey_id = " . $passkeyId . "
                                 AND customers_id = " . $customersId . " FOR UPDATE");
        if ($current->EOF) {
            $db->Execute('ROLLBACK');
            return false;
        }
        $stored = (int)$current->fields['sign_count'];
        if ($stored > 0 && $newCount <= $stored) {
            $db->Execute('ROLLBACK');
            self::audit('clone_warning', $customersId);
            self::debug(['event' => 'clone_warning', 'passkey_id' => $passkeyId, 'stored' => $stored, 'reported' => $newCount]);
            return false;
        }
        $keep = max($stored, $newCount);
        $db->Execute("UPDATE " . TABLE_PASSKEY_CREDENTIALS . "
                      SET sign_count = " . $keep . ", last_used = now()
                      WHERE passkey_id = " . $passkeyId . "
                      AND customers_id = " . $customersId . " LIMIT 1");
        $db->Execute('COMMIT');
        return true;
    }

    /**
     * Friendly default label for a newly added passkey. Best case the
     * AAGUID resolves to the provider name from the community registry
     * ("Apple Passwords", "Google Password Manager"). Otherwise fall back
     * to what the transports imply, then to the generic dated prefix.
     * Naming help only, never a security signal.
     */
    public static function labelForNewCredential($aaguid, string $transports): string
    {
        $when = date('M Y');

        $bin = '';
        if (is_object($aaguid) && method_exists($aaguid, 'getBinaryString')) {
            $bin = (string)$aaguid->getBinaryString();
        } elseif (is_string($aaguid)) {
            $bin = $aaguid;
        }
        if (strlen($bin) === 16) {
            $hex = bin2hex($bin);
            $uuid = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
            if ($uuid !== '00000000-0000-0000-0000-000000000000') {
                $base = defined('PKL_PLUGIN_DIR') ? PKL_PLUGIN_DIR : dirname(__DIR__, 2);
                $mapFile = $base . '/includes/classes/pkl_aaguid_map.php';
                static $map = null;
                if ($map === null) $map = is_file($mapFile) ? (require $mapFile) : [];
                if (is_array($map) && !empty($map[$uuid])) {
                    return $map[$uuid] . ' (' . $when . ')';
                }
            }
        }

        $t = ',' . strtolower($transports) . ',';
        if (strpos($t, ',hybrid,') !== false) {
            return (defined('PKL_LABEL_DEVICE_PHONE') ? PKL_LABEL_DEVICE_PHONE : 'Phone or tablet') . ' (' . $when . ')';
        }
        if (strpos($t, ',usb,') !== false || strpos($t, ',nfc,') !== false || strpos($t, ',ble,') !== false) {
            return (defined('PKL_LABEL_DEVICE_KEY') ? PKL_LABEL_DEVICE_KEY : 'Security key') . ' (' . $when . ')';
        }
        if (strpos($t, ',internal,') !== false) {
            return (defined('PKL_LABEL_DEVICE_THIS') ? PKL_LABEL_DEVICE_THIS : 'This device') . ' (' . $when . ')';
        }
        return (defined('PKL_DEFAULT_LABEL_PREFIX') ? PKL_DEFAULT_LABEL_PREFIX : 'Passkey added') . ' ' . $when;
    }

    /* ------------------------------------------------------------------ */
    /* Email to the customer                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Tells the customer that a passkey was added, so that one added by
     * somebody else is noticed. The passkey is already saved: whatever goes
     * wrong with the email must not reach the answer to the browser.
     */
    public static function emailPasskeyAdded(int $customersId, string $label): void
    {
        global $db;
        if (!defined('PKL_EMAIL_ON_ADD') || PKL_EMAIL_ON_ADD !== 'true' || self::isGuestCustomerId($customersId)) return;

        ob_start();
        try {
            $customer = $db->Execute("SELECT customers_firstname, customers_lastname, customers_email_address
                                      FROM " . TABLE_CUSTOMERS . "
                                      WHERE customers_id = " . (int)$customersId . " LIMIT 1");
            if (!$customer->EOF) {
                $name = self::plainText(trim($customer->fields['customers_firstname'] . ' ' . $customer->fields['customers_lastname']));
                $store = self::plainText(STORE_NAME);
                $link = zen_href_link(FILENAME_PASSKEY_SETTINGS, '', 'SSL', false);
                $paragraphs = [
                    sprintf(self::text('PKL_EMAIL_ADDED_GREETING', 'Hello %s,'), $name),
                    sprintf(self::text('PKL_EMAIL_ADDED_TEXT', 'A passkey was added to your account at %1$s: %2$s. It signs you in without your password. If you added it, there is nothing to do.'), $store, $label),
                    self::text('PKL_EMAIL_ADDED_WARNING', 'If you did not add it, please sign in, remove it on the Passkeys page, and then change your password. A new password alone does not stop a passkey. If you cannot sign in, please contact us.'),
                ];
                $subject = sprintf(self::text('PKL_EMAIL_ADDED_SUBJECT', 'A passkey was added to your account at %s'), $store);
                $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, CHARSET);
                $html = '';
                foreach ($paragraphs as $paragraph) {
                    $html .= '<p>' . $escape($paragraph) . "</p>\n";
                }
                $html .= '<p><a href="' . $link . '">' . $escape(self::text('PKL_EMAIL_ADDED_LINK', 'Open the Passkeys page')) . '</a></p>';

                zen_mail(
                    $name,
                    $customer->fields['customers_email_address'],
                    $subject,
                    implode("\n\n", $paragraphs) . "\n\n" . str_replace('&amp;', '&', $link),
                    $store,
                    EMAIL_FROM,
                    [
                        'EMAIL_SUBJECT' => $escape($subject),
                        'EMAIL_TO_NAME' => $escape($name),
                        'EMAIL_FROM_NAME' => $escape($store),
                        'EMAIL_MESSAGE_HTML' => $html,
                    ],
                    'passkey_added'
                );
            }
        } catch (Throwable $e) {
            self::debug(['event' => 'email_error', 'customers_id' => $customersId, 'msg' => $e->getMessage()]);
        }
        ob_end_clean();
    }

    /**
     * A name as people write it. Before 2.2.3, Zen Cart saves a setting or a
     * name that is edited in the admin with &amp; for &.
     */
    public static function plainText(string $text): string
    {
        return htmlspecialchars_decode($text, ENT_QUOTES);
    }

    /** A text from the language files, or the English one if a store's own copy lacks it. */
    protected static function text(string $constant, string $fallback): string
    {
        return defined($constant) ? (string)constant($constant) : $fallback;
    }

    /* ------------------------------------------------------------------ */
    /* Nudge opt out                                                       */
    /* ------------------------------------------------------------------ */

    public static function nudgeOptedOut(int $customersId): bool
    {
        global $db;
        $r = $db->Execute("SELECT customers_id FROM " . TABLE_PASSKEY_OPTOUT . "
                           WHERE customers_id = " . (int)$customersId . " LIMIT 1");
        return !$r->EOF;
    }

    public static function setNudgeOptOut(int $customersId): void
    {
        global $db;
        if ($customersId <= 0 || self::isGuestCustomerId($customersId)) return;
        $db->Execute("INSERT IGNORE INTO " . TABLE_PASSKEY_OPTOUT . " (customers_id, date_added)
                      VALUES (" . (int)$customersId . ", now())");
    }

    /* ------------------------------------------------------------------ */
    /* Audit and rate limiting                                             */
    /* ------------------------------------------------------------------ */

    public static function clientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return substr(preg_replace('/[^0-9a-fA-F:.]/', '', $ip), 0, 45);
    }

    public static function audit(string $event, int $customersId = 0): void
    {
        global $db;
        $db->Execute("INSERT INTO " . TABLE_PASSKEY_AUDIT . " (event, customers_id, ip_address, date_added)
                      VALUES ('" . zen_db_input(substr($event, 0, 40)) . "',
                              " . (int)$customersId . ",
                              '" . zen_db_input(self::clientIp()) . "', now())");
    }

    /**
     * The proxy's address when Zen Cart takes it for the visitor's, or ''.
     * A proxy names the visitor in a header. When the address in use is not
     * the one it names, all customers share one hourly cap. For the console
     * only: a visitor can send these headers too, so no decision rests on it.
     */
    public static function proxyAddress(): string
    {
        $inUse = @inet_pton(self::clientIp());
        if ($inUse === false) return '';
        $named = [];
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $header) {
            foreach (explode(',', (string)($_SERVER[$header] ?? '')) as $address) {
                $address = @inet_pton(trim($address));
                if ($address !== false) $named[] = $address;
            }
        }
        return ($named === [] || in_array($inUse, $named, true)) ? '' : self::clientIp();
    }

    /** True when this IP is still under the hourly cap for the given event. */
    public static function rateOk(string $event): bool
    {
        global $db;
        $limit = defined('PKL_RATE_IP_HOUR') ? (int)PKL_RATE_IP_HOUR : 120;
        if ($limit <= 0) return true;
        $r = $db->Execute("SELECT COUNT(*) AS cnt FROM " . TABLE_PASSKEY_AUDIT . "
                           WHERE event = '" . zen_db_input($event) . "'
                           AND ip_address = '" . zen_db_input(self::clientIp()) . "'
                           AND date_added > DATE_SUB(now(), INTERVAL 1 HOUR)");
        return ((int)$r->fields['cnt'] < $limit);
    }

    /* ------------------------------------------------------------------ */
    /* Login                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Sign the customer in through Zen Cart's Customer::login() so the
     * passkey path receives the same account maintenance, session values,
     * cart restoration, and authorization data as password login.
     * Returns the redirect URL. Refuses the shared guest and banned accounts.
     */
    public static function loginCustomer(int $customersId, ?string &$failReason = null): ?string
    {
        global $messageStack, $zco_notifier;

        if (self::isGuestCustomerId($customersId) || !class_exists('Customer')) {
            $failReason = 'guest';
            return null;
        }

        $customer = new Customer($customersId);
        if ((int)$customer->getData('customers_authorization') === 4) {
            if (isset($zco_notifier)) $zco_notifier->notify('NOTIFY_LOGIN_BANNED');
            $failReason = 'banned';
            return null;
        }

        $basketBefore = 0;
        if (defined('SHOW_SHOPPING_CART_COMBINED') && (int)SHOW_SHOPPING_CART_COMBINED > 0
            && isset($_SESSION['cart']) && is_object($_SESSION['cart'])) {
            $basketBefore = (int)$_SESSION['cart']->count_contents();
        }

        // OPC can reach the login page while the shared guest account is in
        // session. Clear only the guest-state marker; Customer::login replaces
        // the customer session values and merges/restores the cart itself.
        unset($_SESSION['is_guest_checkout']);
        if (!$customer->login($customersId, true)) {
            $failReason = 'login';
            return null;
        }

        if (function_exists('zen_session_recreate')) {
            zen_session_recreate();
        }
        unset($_SESSION['pkl_challenge_login'], $_SESSION['pkl_challenge_reg']);
        if (isset($zco_notifier)) $zco_notifier->notify('NOTIFY_LOGIN_SUCCESS');

        $basketAfter = (isset($_SESSION['cart']) && is_object($_SESSION['cart']))
            ? (int)$_SESSION['cart']->count_contents() : 0;
        if (defined('SHOW_SHOPPING_CART_COMBINED') && (int)SHOW_SHOPPING_CART_COMBINED > 0
            && $basketAfter > 0 && $basketBefore !== $basketAfter && isset($messageStack)) {
            if ((int)SHOW_SHOPPING_CART_COMBINED === 2) {
                $messageStack->add_session('header', WARNING_SHOPPING_CART_COMBINED, 'caution');
            } elseif ((int)SHOW_SHOPPING_CART_COMBINED === 1) {
                $snapshotGet = $_SESSION['navigation']->snapshot['get'] ?? [];
                $hasGvNo = isset($_GET['gv_no']) || (is_array($snapshotGet) && isset($snapshotGet['gv_no']));
                if (!$hasGvNo) {
                    $messageStack->add_session('shopping_cart', WARNING_SHOPPING_CART_COMBINED, 'caution');
                    return zen_href_link(FILENAME_SHOPPING_CART, '', 'NONSSL');
                }
                $messageStack->add_session('header', WARNING_SHOPPING_CART_COMBINED, 'caution');
            }
        }

        if ($customer->getData('activation_required')) {
            if (isset($_SESSION['navigation']) && is_object($_SESSION['navigation'])) {
                $_SESSION['navigation']->clear_snapshot();
            }
            return zen_href_link(CUSTOMERS_AUTHORIZATION_FILENAME, '', 'SSL');
        }

        if (isset($_SESSION['navigation']) && is_object($_SESSION['navigation'])
            && !empty($_SESSION['navigation']->snapshot['page'])) {
            $snapshot = $_SESSION['navigation']->snapshot;
            $_SESSION['navigation']->clear_snapshot();
            if (self::isReturnablePage((string)$snapshot['page'])
                && is_array($snapshot['get'] ?? [])
                && function_exists('zen_array_to_string')) {
                return zen_href_link(
                    $snapshot['page'],
                    zen_array_to_string($snapshot['get'] ?? [], [zen_session_name()]),
                    $snapshot['mode'] ?? 'SSL'
                );
            }
        }
        return zen_href_link(FILENAME_DEFAULT, '', 'SSL');
    }

    /**
     * Whether a navigation snapshot page can be returned to after sign-in.
     * Excludes sign-in pages and pages that only render inside a popup or
     * serve background requests (popup_*, quickview, ajax endpoints).
     */
    public static function isReturnablePage(string $page): bool
    {
        $page = strtolower(trim($page));
        if ($page === '' || !preg_match('/^[a-z0-9_]+$/', $page)) {
            return false;
        }
        $excluded = ['login', 'logoff', 'create_account', 'password_forgotten', 'passkey_settings'];
        foreach (['FILENAME_LOGIN', 'FILENAME_LOGOFF', 'FILENAME_CREATE_ACCOUNT', 'FILENAME_PASSWORD_FORGOTTEN', 'FILENAME_PASSKEY_SETTINGS'] as $constant) {
            if (defined($constant)) {
                $excluded[] = strtolower((string)constant($constant));
            }
        }
        if (in_array($page, $excluded, true)) {
            return false;
        }
        return !preg_match('/^popup_|quick_?view|(^|_)ajax(_|$)/', $page);
    }

    /* ------------------------------------------------------------------ */
    /* Debug log (JSON lines, ASCII only, QuickCart convention)            */
    /* ------------------------------------------------------------------ */

    public static function debug(array $data): void
    {
        if (!defined('PKL_DEBUG_LOG') || PKL_DEBUG_LOG !== 'true') return;
        $data = ['ts' => date('Y-m-d H:i:s')] + $data;
        $line = json_encode($data, JSON_UNESCAPED_SLASHES);
        if ($line === false) return;
        $line = preg_replace('/[^\x20-\x7E]/', '?', $line);
        $dir = defined('DIR_FS_LOGS') ? DIR_FS_LOGS : (defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG . 'logs' : sys_get_temp_dir());
        @file_put_contents(rtrim($dir, '/') . '/passkey_login_debug.log', $line . "\n", FILE_APPEND);
    }

    /* ------------------------------------------------------------------ */
    /* Encoding helpers                                                    */
    /* ------------------------------------------------------------------ */

    public static function b64urlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $s): string
    {
        $pad = strlen($s) % 4;
        if ($pad > 0) $s .= str_repeat('=', 4 - $pad);
        $out = base64_decode(strtr($s, '-_', '+/'), true);
        return ($out === false) ? '' : $out;
    }
}
