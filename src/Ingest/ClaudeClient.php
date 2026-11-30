<?php

declare(strict_types=1);

namespace CoaVault\Ingest;

/**
 * Thin client over Anthropic's Messages API for reading a Certificate of Analysis.
 *
 * Uses the WordPress HTTP API (no Composer dependency, so the plugin stays
 * drop-in installable) to POST the certificate — an image as a vision block, a
 * PDF as a document block — and asks for a fixed JSON shape via structured
 * outputs. Every failure path returns [] so the scan flow degrades to manual
 * entry rather than erroring the metabox.
 */
final class ClaudeClient
{
    private const ENDPOINT      = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION   = '2023-06-01';
    private const DEFAULT_MODEL = 'claude-haiku-5-5';

    // Models that predate the effort parameter and reject it with a 400 (which would turn
    // every scan into a silent manual-entry fallback). Of the models still served that is
    // Claude Haiku 4.5 and the deprecated Claude Sonnet 4.5 (retiring 2026-11-30); the rest
    // are retired and listed for completeness. Every later model accepts the parameter —
    // though not every level, see below — so new IDs need no entry here.
    private const NO_EFFORT_PREFIXES = [
        'claude-haiku-4-5',
        'claude-sonnet-4-5',
        'claude-opus-4-1',
        'claude-opus-4-20250514',
        'claude-sonnet-4-20250514',
        'claude-3',
    ];

    // Effort-capable models that lack the top levels. A level a model doesn't offer is
    // stepped DOWN to `high` (never up), so an ambitious coa_vault_claude_effort value
    // degrades instead of failing every scan with a 400.
    private const NO_XHIGH_PREFIXES = ['claude-opus-4-5', 'claude-opus-4-6', 'claude-sonnet-4-6'];
    private const NO_MAX_PREFIXES   = ['claude-opus-4-5'];

    // Anthropic limits: 10 MB per image and ~32 MB per request, measured on the
    // BASE64 payload (which is ~33% larger than the raw bytes). Guard against the
    // encoded size so an oversized scan fails cleanly to manual entry, never a
    // doomed API round-trip.
    private const MAX_IMAGE_B64 = 10 * 1024 * 1024;
    private const MAX_DOC_B64   = 30 * 1024 * 1024;

    /** Why the last extract() returned [] ('' when it succeeded or never ran), for the UI. */
    private string $last_error = '';

    public function __construct(private string $api_key)
    {
    }

    public function last_error(): string
    {
        return $this->last_error;
    }

    public function is_ready(): bool
    {
        return $this->api_key !== '';
    }

    /**
     * Read a certificate and return the extracted fields, or [] on any failure.
     *
     * The date comes back as `analysis_date_as_printed`: the certificate's own text, NOT
     * converted. Normalize::date() turns it into ISO (or refuses an ambiguous one), so a
     * read date follows the same rules and `coa_vault_date_order` setting as a typed one.
     *
     * @return array{lab?:?string,batch?:?string,purity_samples?:array<int,float|int>,mass_samples?:array<int,float|int>,analysis_date_as_printed?:?string,peptide?:?string,size?:?string,verify_url?:?string,certificate_count?:int,characteristics?:array<int,array{name:string,value:string,unit:string}>}
     */
    public function extract(string $bytes, string $mime): array
    {
        $this->last_error = '';
        if (!$this->is_ready() || $bytes === '') {
            return [];
        }

        $media = $this->media_block($mime, $bytes);
        if ($media === null) {
            $this->last_error = __('the file is too large for the AI to read', 'coa-vault');
            return []; // unsupported type — caller falls back to manual entry
        }

        $model  = self::model();
        $output = ['format' => ['type' => 'json_schema', 'schema' => self::schema()]];
        $effort = self::effort($model);
        if ($effort !== '') {
            $output['effort'] = $effort;
        }

        $body = [
            'model'      => $model,
            // Room for the model's thinking as well as the answer. Newer models think by
            // default and that thinking counts toward this cap, and their tokenizer counts
            // the same text ~30% higher than Haiku 4.5's. A read that hits the cap ends as
            // stop_reason max_tokens, treated below as "nothing read" — the silent failure
            // 0.2.4 fixed by raising 1024 to 4096 for dense blend COAs. It is a ceiling,
            // not a spend: a normal read uses a small fraction of it.
            'max_tokens' => 16000,
            'messages'   => [[
                'role'    => 'user',
                'content' => [$media, ['type' => 'text', 'text' => self::PROMPT]],
            ]],
            'output_config' => $output,
        ];

        // A thinking model reading a multi-page PDF can take well over 30 s; give the read
        // room (and PHP, whose own limit would otherwise cut it off first).
        if (function_exists('set_time_limit')) {
            @set_time_limit(150); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- disabled on some hosts
        }
        $response = wp_remote_post(self::ENDPOINT, [
            'timeout'    => 120,
            // WordPress's default User-Agent carries the site URL; the readme promises that
            // only the certificate and a fixed instruction leave the store, so send our own.
            'user-agent' => 'COA-Vault/' . COA_VAULT_VERSION,
            'headers'    => [
                'x-api-key'         => $this->api_key,
                'anthropic-version' => self::API_VERSION,
                'content-type'      => 'application/json',
            ],
            'body'       => wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            $this->last_error = str_contains(strtolower($response->get_error_message()), 'timed out')
                ? __('the AI request timed out', 'coa-vault')
                : __('the AI service could not be reached', 'coa-vault');
            return [];
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $this->last_error = in_array($code, [401, 403], true)
                ? __('the Anthropic API key was rejected', 'coa-vault')
                /* translators: %d: HTTP status code */
                : sprintf(__('the AI service answered with an error (HTTP %d)', 'coa-vault'), $code);
            return [];
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        // Refusal or a max_tokens cutoff both mean "no trustworthy read" — a
        // truncated structured output is not guaranteed to be valid JSON anyway.
        if (!is_array($data) || in_array($data['stop_reason'] ?? '', ['refusal', 'max_tokens'], true)) {
            $this->last_error = __('the AI could not read this certificate', 'coa-vault');
            return [];
        }

        // Structured outputs guarantee the first TEXT block is valid JSON. Select it by
        // type, not position: models that think put thinking blocks ahead of it.
        $text = '';
        foreach ((array) ($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text = (string) ($block['text'] ?? '');
                break;
            }
        }
        $fields = json_decode($text, true);
        if (!is_array($fields)) {
            $this->last_error = __('the AI could not read this certificate', 'coa-vault');
            return [];
        }
        return $fields;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function media_block(string $mime, string $bytes): ?array
    {
        $b64 = base64_encode($bytes);
        $len = strlen($b64);
        if (str_starts_with($mime, 'image/')) {
            if ($len > self::MAX_IMAGE_B64) {
                return null; // over the API's per-image limit → caller falls back to manual
            }
            return ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64]];
        }
        if ($mime === 'application/pdf') {
            if ($len > self::MAX_DOC_B64) {
                return null;
            }
            return ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $b64]];
        }
        return null;
    }

    /** Default model, overridable per-site (e.g. claude-sonnet-5-5 for dense COAs). */
    private static function model(): string
    {
        if (defined('COA_VAULT_CLAUDE_MODEL') && (string) COA_VAULT_CLAUDE_MODEL !== '') {
            return (string) COA_VAULT_CLAUDE_MODEL;
        }
        return (string) apply_filters('coa_vault_claude_model', self::DEFAULT_MODEL);
    }

    /**
     * How much the model thinks, sent as output_config.effort. Reading one certificate
     * into a fixed JSON shape is simple, high-volume extraction — what the docs recommend
     * `low` for — and Haiku 4.5 did it with no thinking at all. Newer models think by
     * default (Haiku 5.5 at `medium`), which only adds latency and cost here and eats into
     * max_tokens. Filterable via `coa_vault_claude_effort` (low|medium|high|xhigh|max;
     * the filter also receives the model); return '' to send none and use the model's own
     * default. `xhigh` and `max` exist only on some models — where a model lacks the level
     * asked for, `high` is sent instead.
     */
    private static function effort(string $model): string
    {
        $effort = strtolower(trim((string) apply_filters('coa_vault_claude_effort', 'low', $model)));
        if (!in_array($effort, ['low', 'medium', 'high', 'xhigh', 'max'], true)) {
            return '';
        }
        if (self::has_prefix($model, self::NO_EFFORT_PREFIXES)) {
            return '';
        }
        if (($effort === 'xhigh' && self::has_prefix($model, self::NO_XHIGH_PREFIXES))
            || ($effort === 'max' && self::has_prefix($model, self::NO_MAX_PREFIXES))) {
            return 'high';
        }
        return $effort;
    }

    /** @param string[] $prefixes */
    private static function has_prefix(string $model, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($model, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string,mixed> */
    private static function schema(): array
    {
        $nullable = static fn (string $t): array => ['anyOf' => [['type' => $t], ['type' => 'null']]];
        return [
            'type'                 => 'object',
            'additionalProperties' => false,
            'properties'           => [
                'lab'           => $nullable('string'),
                'batch'         => $nullable('string'),
                // Raw per-sample measurements — the model lists them, the server
                // averages (LLMs are unreliable at arithmetic, and listing avoids
                // replicates leaking into characteristics).
                'purity_samples' => ['type' => 'array', 'items' => ['type' => 'number']],
                'mass_samples'   => ['type' => 'array', 'items' => ['type' => 'number']],
                // Copied verbatim, never converted: the model can't know whether 06/04/2026
                // is June 4 or 6 April, and asking it for ISO made it guess silently.
                'analysis_date_as_printed' => $nullable('string'),
                'peptide'       => $nullable('string'),
                'size'          => $nullable('string'),
                'verify_url'    => $nullable('string'),
                // How many distinct certificates the document holds — drives a warning
                // (we never silently merge two variants/batches from one file).
                'certificate_count' => ['type' => 'integer'],
                // Extra measured figures — one entry per blend component's mass, or
                // any other distinct analyte. Empty for a plain single-analyte COA.
                'characteristics' => [
                    'type'  => 'array',
                    'items' => [
                        'type'                 => 'object',
                        'additionalProperties' => false,
                        'properties'           => [
                            'name'  => ['type' => 'string'],
                            'value' => ['type' => 'string'],
                            'unit'  => ['type' => 'string'],
                        ],
                        'required' => ['name', 'value', 'unit'],
                    ],
                ],
            ],
            'required' => ['lab', 'batch', 'purity_samples', 'mass_samples', 'analysis_date_as_printed', 'peptide', 'size', 'verify_url', 'certificate_count', 'characteristics'],
        ];
    }

    private const PROMPT = <<<'TXT'
You are reading a laboratory Certificate of Analysis (COA) for a research peptide or chemical. Extract the fields below and return JSON. Use null for anything not clearly stated on the document — do not guess or infer.

Report only values that are actually MEASURED and printed in the results. Never derive a measurement from the product's declared / nominal label: the size in a sample or product name (e.g. the "10mg" in "Tirzepatide 10mg") is the label, NOT a measured result. A sterility-only or identity-only certificate has no measured mass or purity — leave those sample lists empty.

- certificate_count: the number of DISTINCT certificates of analysis in this document — each covering a different batch, size/strength variant, or product. Count separate certificates, NOT pages (one certificate can span several pages; a single certificate is still 1). A normal single-COA file is 1. When extracting every other field below, read ONLY the FIRST certificate — never merge or average values across different certificates.
- lab: the testing laboratory's name exactly as printed — ANY lab, not only well-known ones (common ones include Janoshik, Chromate, AccuMark Labs, TrustPointe, BT Lab Testing, but use whatever lab the certificate actually names).
- batch: the batch / lot number / identifier. If there is no field literally labelled "Batch" or "Lot", use the client's batch identifier even when it is labelled differently (e.g. a "Client SID" like "POL-T10-17", or a manufacturer batch code) — but NOT the lab's own internal sample/task/job number.
- purity_samples: a list of EVERY measured purity %, one number per result printed (no % sign). A single purity is a one-element list (e.g. [99.02]); three replicate purities are [99.180, 99.147, 99.168]; a blend's total purity goes here too. Empty list [] if no purity is measured. Do NOT average or pick one — list each measured value exactly as printed; the system averages them.
- mass_samples: a list of EVERY measured net ACTIVE / peptide content in MILLIGRAMS for a SINGLE-compound product, one number per result printed (a single mass is [11.7]; three replicate masses are [9.98, 9.86, 10.19]). Use the peptide content, NOT the total sample or fill mass that includes excipients or diluent (e.g. for Peptide Content 37.4 mg / Excipients 47.3 mg / Sample Mass 84.7 mg, use [37.4] and put the excipient and sample-mass figures in characteristics). mass_samples MUST be an empty list [] when ANY of these is true: the certificate tests MORE THAN ONE active compound (a BLEND such as "BPC-157 + TB-500" has NO single main mass — put every component's mass in characteristics, never here); the content is in a NON-mg unit (mL, mcg/µg, g, IU/EU — put it in characteristics with its real unit); or no mass is measured. Do NOT average or pick one — list each value; the system averages them.
- analysis_date_as_printed: the date of analysis, i.e. the date labelled as the analysis / test / tested date. If the certificate prints no such date, use the date its results were published, reported or issued (e.g. "Published Date", "Report Date", "Date Reported", "Issue Date") instead. Never use a received, sampled, manufacture or expiry date. Copy the chosen date EXACTLY as it is printed on the certificate: the same numbers in the same order, the same separators, and the month spelled as printed (e.g. "06/04/2026", "25.03.2026", "8 Jan 2026", "March 25, 2026", "2026-03-25"). Do NOT convert it to another format or reorder its parts, and do NOT decide whether a date such as 06/04/2026 means June 4 or 6 April: the system works that out from the store's own setting. Copy only the date, leaving out any time of day or weekday. Use null if neither an analysis date nor a published / reported / issued date is printed.
- peptide: the product / compound name tested. For a blend, name all actives (e.g. "BPC-157 + TB-500").
- size: the product's labelled size / strength shown in the sample or product name (e.g. "10mg", "5mg", "10ml", "2mg") — the declared vial size that identifies which variation the certificate is for. This is the LABEL, not a measurement (it is fine that the same number is excluded from mass_mg). Use null if no size is shown.
- verify_url: the verification URL printed on the certificate, copied EXACTLY as shown, including the https:// scheme (add https:// if the document omits it). This is the LAB'S certificate-verification page (where the certificate/batch is confirmed against the lab's own records) — it is NEVER a chemical or compound reference link: do NOT return a PubChem, NCBI, Wikipedia, ChemSpider, DrugBank, Sigma-Aldrich or similar database URL (those describe the molecule, they do not verify the certificate), even when it is the only URL printed — return null in that case. Do NOT invent, assemble, or guess a link: never build one by appending a sample/lot code or key to a domain (e.g. do not turn the domain "ACCUMARKLABS.COM" plus a code "UCSD-8SPY" into "accumarklabs.com/UCSD-8SPY"). If the document prints a full verification URL that already contains a key/code (e.g. "...?Key=253K78SPJVNU" or "...?accuverify_code=VXP3-4VZC"), return it exactly. If it only prints a bare verification page or domain (with any code shown separately, not as part of a URL), return just that page/domain as printed. If no verification URL is clearly printed, return null. A QR code alone is not a URL — do not transcribe one.
- characteristics: ONLY the rows of the certificate's RESULTS / tests table, EXCEPT the main compound's purity and mass (which you already returned as purity_samples / mass_samples). Each entry is {name, value, unit} and is one of: (a) a blend component's measured mass, e.g. {"name":"BPC-157","value":"11.65","unit":"mg"}; (b) a distinct measured property (potency assay, excipient content, pH, fill volume, a non-mg content figure); or (c) a qualitative test result (sterility, endotoxin, identity — value "Pass" / "Not Detected" / the text result, unit empty). A sterility-only or identity-only certificate's single test result MUST be captured here. When you include the TOTAL / sample mass (the figure that includes excipients or fillers, distinct from the main active content you returned in mass_samples), name that row "Sample Mass" — not just "Mass" — so it is not confused with the main active-content mass. STRICTLY EXCLUDE anything that is not a results-table row — do NOT add entries for the verification key or URL, sample/task/order/SID/job numbers, batch or lot, lab name, any date, client or manufacturer, the product/sample name, the declared size, or general appearance/description text from the header. Do NOT include the main compound's replicate masses or purities (those are in mass_samples / purity_samples) and do NOT repeat values already captured elsewhere: the overall/blend purity, the main content mass (e.g. a "Quantity" or "Content" mg row equal to the peptide content), the product identity/name (e.g. an "Identity = <product name>" row), or an FTIR identification / composition narrative (a long sentence like "FTIR sample spectrum confirms the presence of …" — skip it entirely). Use an empty array [] when the results table has no row other than the main purity and mass. For a non-numeric result put the text in value and leave unit empty.
TXT;
}
