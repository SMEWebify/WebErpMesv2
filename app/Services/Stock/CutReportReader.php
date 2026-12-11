<?php

namespace App\Services\Stock;

use App\Services\AI\AISettingsResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfTextParser;

/**
 * Lit un rapport d'imbrication imprimé par la FAO (« Liste de commande » BySoft,
 * feuille d'imbrication de toute autre FAO), en PDF, scanné ou photographié,
 * avec le provider IA choisi dans Intégrations → IA.
 *
 * Rend les imbrications sous la forme de CutDeclaration::readPath() : l'écran
 * de déclaration les traite comme celles d'un programme. Rien n'est écrit ici,
 * l'utilisateur relit tout (tôles, pièces, chutes) avant de valider.
 *
 * Claude reçoit le document lui-même (PDF ou image). Une API compatible OpenAI
 * reçoit l'image, ou seulement le texte d'un PDF (un PDF scanné n'en a pas).
 */
class CutReportReader
{
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    /** Les petites étiquettes d'un plan de coupe restent lisibles. */
    private const MAX_IMAGE_SIDE = 2000;

    private const MAX_TEXT = 40000;

    private const MIN_TEXT = 20;

    /** Un rapport de plusieurs pages se lit plus lentement qu'une réponse courte. */
    private const MIN_TIMEOUT = 120;

    private const MAX_TOKENS = 4096;

    public function __construct(private readonly AISettingsResolver $settings)
    {
    }

    /** Claude exige une clé ; une API compatible OpenAI, une URL. */
    public function isAvailable(): bool
    {
        $provider = $this->settings->activeProvider();

        return $provider === 'claude'
            ? ! empty($this->settings->claude()['api_key'])
            : ! empty($this->settings->openAiCompatible($provider)['base_url']);
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws RuntimeException message affichable tel quel
     */
    public function read(UploadedFile $file): array
    {
        if (! $this->isAvailable()) {
            throw new RuntimeException(__('cut_declaration.ai.unavailable'));
        }

        $extension = mb_strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw new RuntimeException(__('cut_declaration.ai.unsupported'));
        }

        @set_time_limit(self::MIN_TIMEOUT + 30);

        $provider = $this->settings->activeProvider();
        $content = $provider === 'claude'
            ? $this->viaClaude($file, $extension)
            : $this->viaOpenAiCompatible($provider, $file, $extension);

        return self::toNests($this->decode($content));
    }

    private function viaClaude(UploadedFile $file, string $extension): string
    {
        $config = $this->settings->claude();
        $block = $extension === 'pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf',
                'data' => base64_encode((string) file_get_contents($file->getRealPath()))]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg',
                'data' => base64_encode($this->shrink($file))]];

        try {
            $response = Http::withHeaders([
                'x-api-key' => $config['api_key'],
                'anthropic-version' => $this->settings->claudeApiVersion(),
            ])
                ->acceptJson()
                ->timeout(max((int) $config['timeout'], self::MIN_TIMEOUT))
                ->post($this->settings->claudeEndpoint(), [
                    'model' => $config['model'],
                    'max_tokens' => self::MAX_TOKENS,
                    'temperature' => 0,
                    'system' => $this->systemPrompt(),
                    'messages' => [[
                        'role' => 'user',
                        'content' => [$block, ['type' => 'text', 'text' => $this->prompt()]],
                    ]],
                ]);
        } catch (\Throwable $e) {
            Log::warning('Cut report read unreachable', ['provider' => 'claude', 'error' => $e->getMessage()]);
            throw new RuntimeException(__('cut_declaration.ai.unreachable'));
        }

        if ($response->failed()) {
            Log::warning('Cut report read failed', [
                'provider' => 'claude',
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);
            throw new RuntimeException(__('cut_declaration.ai.failed', ['status' => $response->status()]));
        }

        return (string) collect($response->json('content', []))
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');
    }

    /** Appel direct sans outils, comme la lecture des plans PDF. */
    private function viaOpenAiCompatible(string $provider, UploadedFile $file, string $extension): string
    {
        $config = $this->settings->openAiCompatible($provider);

        if ($extension === 'pdf') {
            $text = $this->textLayer($file);
            if (mb_strlen($text) < self::MIN_TEXT) {
                throw new RuntimeException(__('cut_declaration.ai.scanned_pdf'));
            }
            $content = "Texte extrait du PDF (l'ordre des mots peut être désordonné) :\n\n{$text}\n\n" . $this->prompt();
        } else {
            $content = [
                ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . base64_encode($this->shrink($file))]],
                ['type' => 'text', 'text' => $this->prompt()],
            ];
        }

        try {
            $http = Http::acceptJson()->timeout(max((int) $config['timeout'], self::MIN_TIMEOUT));
            if (! empty($config['api_key'])) {
                $http = $http->withToken($config['api_key']);
            }

            $response = $http->post($config['base_url'] . '/chat/completions', [
                'model' => $config['model'],
                'max_tokens' => self::MAX_TOKENS,
                'temperature' => 0,
                'messages' => [
                    ['role' => 'system', 'content' => $this->systemPrompt()],
                    ['role' => 'user', 'content' => $content],
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Cut report read unreachable', ['provider' => $provider, 'error' => $e->getMessage()]);
            throw new RuntimeException(__('cut_declaration.ai.unreachable'));
        }

        if ($response->failed()) {
            Log::warning('Cut report read failed', [
                'provider' => $provider,
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);
            throw new RuntimeException(__('cut_declaration.ai.failed', ['status' => $response->status()]));
        }

        return (string) $response->json('choices.0.message.content', '');
    }

    private function textLayer(UploadedFile $file): string
    {
        try {
            $text = (new PdfTextParser())->parseFile($file->getRealPath())->getText();
        } catch (\Throwable $e) {
            throw new RuntimeException(__('cut_declaration.ai.unreadable'));
        }

        return mb_substr(trim(preg_replace('/[ \t]+/u', ' ', $text) ?? ''), 0, self::MAX_TEXT);
    }

    /** Photo réduite, redressée (EXIF) et ré-encodée en JPEG. */
    private function shrink(UploadedFile $file): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new RuntimeException(__('cut_declaration.ai.unreadable'));
        }

        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
            $angle = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($angle !== 0) {
                $image = imagerotate($image, $angle, 0);
            }
        }

        $ratio = self::MAX_IMAGE_SIDE / max(imagesx($image), imagesy($image));
        if ($ratio < 1) {
            $image = imagescale($image, (int) round(imagesx($image) * $ratio), (int) round(imagesy($image) * $ratio));
        }

        ob_start();
        imagejpeg($image, null, 88);

        return (string) ob_get_clean();
    }

    /** @return array<string, mixed> */
    private function decode(string $content): array
    {
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        $data = ($start !== false && $end !== false && $end > $start)
            ? json_decode(substr($content, $start, $end - $start + 1), true)
            : null;

        if (! is_array($data)) {
            Log::warning('Cut report read: unexpected answer', ['content' => mb_substr($content, 0, 500)]);
            throw new RuntimeException(__('cut_declaration.ai.bad_answer'));
        }

        if (($data['is_nesting_report'] ?? true) === false) {
            throw new RuntimeException(__('cut_declaration.ai.not_a_report'));
        }

        return $data;
    }

    /**
     * Réponse du modèle ramenée à la forme de CutDeclaration::readPath(). Ce qui
     * ne se lit pas proprement est laissé vide, jamais deviné ; une imbrication
     * sans format ni pièce est écartée.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    public static function toNests(array $data): array
    {
        $material = self::text($data['material'] ?? null);
        $thickness = self::number($data['thickness'] ?? null);
        $out = [];
        $keys = [];

        foreach (is_array($data['nests'] ?? null) ? $data['nests'] : [] as $i => $nest) {
            if (! is_array($nest)) {
                continue;
            }

            $sheetQty = self::number($nest['sheet_qty'] ?? null) ?? 1.0;

            // Quantité lue par tôle ; l'écran attend le total de l'imbrication, comme un .bvc.
            $parts = [];
            foreach (is_array($nest['parts'] ?? null) ? $nest['parts'] : [] as $part) {
                $reference = is_array($part) ? self::text($part['reference'] ?? null) : null;
                $qty = is_array($part) ? self::number($part['qty_per_sheet'] ?? null) : null;
                if ($reference !== null && $qty !== null) {
                    $parts[] = ['reference' => $reference, 'qty' => $qty * $sheetQty];
                }
            }

            $sheetX = self::number($nest['sheet_x'] ?? null);
            $sheetY = self::number($nest['sheet_y'] ?? null);
            if ($parts === [] && $sheetX === null && $sheetY === null) {
                continue;
            }

            $usage = self::number($nest['usage_percent'] ?? null);

            // Clé = nom de l'imbrication : la même feuille relue redonne la même clé (pas de doublon).
            $name = self::text($nest['name'] ?? null) ?? __('cut_declaration.ai.nest_name', ['n' => $i + 1]);
            $key = $name;
            for ($n = 2; isset($keys[mb_strtolower($key)]); $n++) {
                $key = $name . ' (' . $n . ')';
            }
            $keys[mb_strtolower($key)] = true;

            $remnants = [];
            foreach (is_array($nest['remnants'] ?? null) ? $nest['remnants'] : [] as $remnant) {
                $x = is_array($remnant) ? self::number($remnant['x_size'] ?? null) : null;
                $y = is_array($remnant) ? self::number($remnant['y_size'] ?? null) : null;
                if ($x !== null && $y !== null) {
                    // Une chute par tôle découpée, comme un programme BySoft.
                    $remnants[] = ['x_size' => $x, 'y_size' => $y, 'qty' => max(1, (int) round($sheetQty))];
                }
            }

            $out[] = [
                'key'           => $key,
                'name'          => $key,
                'material'      => self::text($nest['material'] ?? null) ?? $material,
                'thickness'     => self::number($nest['thickness'] ?? null) ?? $thickness,
                'sheet_x'       => $sheetX,
                'sheet_y'       => $sheetY,
                'sheet_qty'     => $sheetQty,
                'usage_percent' => $usage !== null && $usage <= 100 ? round($usage, 1) : null,
                'parts'         => $parts,
                'svg'           => null,
                'remnants'      => $remnants,
            ];
        }

        return $out;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, 190);
    }

    private static function number(mixed $value): ?float
    {
        if (is_string($value)) {
            $value = str_replace([',', ' ', "\u{00A0}"], ['.', '', ''], $value);
        }

        return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
Tu lis des rapports d'imbrication de découpe laser, plasma ou jet d'eau (liste de commande,
feuille d'imbrication, plan de coupe) imprimés par un logiciel de FAO, en PDF, scannés ou
photographiés. Tu réponds uniquement par un objet JSON, sans texte autour.

Règles :
- N'invente rien. Une information absente ou illisible vaut null.
- Une imbrication (plan de coupe, nest, programme) = une disposition de pièces sur un format de tôle.
- Les dimensions sont en millimètres : convertis si le document indique une autre unité
  (« 2,220 x 1,5 m » = 2220 x 1500).
- Les quantités de pièces sont celles d'UNE tôle de l'imbrication (colonne « Nombre » du plan
  de coupe), jamais le total de la commande.
PROMPT;
    }

    private function prompt(): string
    {
        return <<<'PROMPT'
Renvoie cet objet JSON :
{
  "is_nesting_report": true si le document décrit une ou plusieurs imbrications de tôle, false sinon,
  "material": "matière / nuance du travail (ex. S235, 304L)",
  "thickness": épaisseur en mm (nombre),
  "nests": [
    {
      "name": "nom de l'imbrication tel qu'imprimé (ex. JOB-01)",
      "material": "matière si elle diffère de celle du travail, sinon null",
      "thickness": épaisseur si elle diffère, sinon null,
      "sheet_x": longueur du format de tôle (panneau) en mm,
      "sheet_y": largeur du format de tôle en mm,
      "sheet_qty": nombre de tôles découpées avec cette imbrication (passages, répétitions, multiplicité),
      "usage_percent": taux d'utilisation de la tôle en % (100 - déchet si seul le déchet est donné),
      "parts": [ { "reference": "nom de la pièce tel qu'imprimé, sur une ligne", "qty_per_sheet": nombre de cette pièce sur UNE tôle } ],
      "remnants": [ { "x_size": longueur de la chute en mm, "y_size": largeur en mm } ]
    }
  ]
}
"remnants" ne liste que les chutes que le document indique (cotes écrites sur le plan ou dans
un tableau des chutes) ; aucune chute indiquée = [].
PROMPT;
    }
}
