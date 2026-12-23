<?php
/**
 * CASPA School OS – api/ai.php
 *
 * CASPA AI Educational Assistant Backend:
 * Connects to Google Gemini API when GEMINI_API_KEY is configured.
 * Provides rich intelligent fallback responses when external credentials are pending.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/config/config.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();

$user = current_user();
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Method not allowed.', 405);
    exit;
}

$rawInput  = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
$prompt    = trim((string) ($jsonInput['prompt'] ?? $_POST['prompt'] ?? ''));
if ($prompt === '') {
    json_fail('Please enter a question or prompt.', 422);
    exit;
}
if (mb_strlen($prompt) > 2000) {
    json_fail('Prompt cannot exceed 2000 characters.', 422);
    exit;
}

// 1. Check for Gemini API Key
$apiKey = defined('GEMINI_API_KEY') ? (string) constant('GEMINI_API_KEY') : (string) getenv('GEMINI_API_KEY');

if (!empty($apiKey) && $apiKey !== 'your-gemini-key-here') {
    // Live Gemini API call
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=' . urlencode($apiKey);

    $systemInstruction = "You are CASPA AI, an intelligent, encouraging, and accurate school learning assistant inside the CASPA School OS. User name: {$user['name']}, role: {$user['role']}. Provide structured, helpful, educational guidance with clear steps, markdown bullet points, and brief encouraging notes.";

    $payload = json_encode([
        'contents' => [
            ['role' => 'user', 'parts' => [['text' => $systemInstruction . "\n\nUser Question: " . $prompt]]]
        ],
        'generationConfig' => [
            'temperature' => 0.7,
            'maxOutputTokens' => 800,
        ]
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 12,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($httpCode === 200 && $response) {
        $json = json_decode($response, true);
        $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!empty($text)) {
            json_ok(['reply' => $text, 'source' => 'gemini-live']);
            exit;
        }
    }
}

// 2. Intelligent Context-Aware Fallback when external API key is pending
$pLower = strtolower($prompt);
$reply = '';

if (str_contains($pLower, 'photosynthesis') || str_contains($pLower, 'science') || str_contains($pLower, 'plant')) {
    $reply = "### Photosynthesis Explained 🌿\n\n**Photosynthesis** is the biological process by which green plants, algae, and certain bacteria convert sunlight energy into chemical energy stored in glucose.\n\n#### The Basic Equation:\n`6CO₂ + 6H₂O + Light Energy → C₆H₁₂O₆ + 6O₂`\n*(Carbon Dioxide + Water + Sunlight → Glucose + Oxygen)*\n\n#### Key Stages:\n1. **Light-Dependent Reactions (in Thylakoid membranes):** Chlorophyll absorbs photons, water molecules are split (photolysis) releasing oxygen gas (O₂), and energy carriers (ATP and NADPH) are generated.\n2. **Light-Independent Reactions / Calvin Cycle (in Stroma):** Carbon dioxide (CO₂) is fixed into sugar (glucose) using the stored ATP and NADPH.\n\n*Tip for class tests:* Always remember that chlorophyll primarily absorbs blue and red wavelengths while reflecting green light!";
} elseif (str_contains($pLower, 'polynomial') || str_contains($pLower, 'algebra') || str_contains($pLower, 'factor') || str_contains($pLower, 'math')) {
    $reply = "### Factoring Polynomials & Algebraic Working 📐\n\nFactoring is the reverse of multiplying polynomials. Here is the step-by-step method:\n\n#### 1. Always check for a Common Monomial Factor (GCF):\nExample: `3x² + 6x = 3x(x + 2)`\n\n#### 2. Difference of Two Squares Formula:\n`a² - b² = (a + b)(a - b)`\nExample: `x² - 25 = (x + 5)(x - 5)`\n\n#### 3. Factoring Quadratic Trinomials `x² + bx + c`:\nFind two numbers that multiply to `c` and add to `b`.\nExample: `x² + 7x + 12` → numbers are 3 and 4, so `(x + 3)(x + 4)`.\n\n#### 4. Factoring by Grouping (4 terms):\nGroup into pairs, factor each pair, then extract the common binomial factor.\n\n*Homework Tip:* Check your factors by multiplying them back out using FOIL!";
} elseif (str_contains($pLower, 'essay') || str_contains($pLower, 'english') || str_contains($pLower, 'writing')) {
    $reply = "### Structuring a Strong School Essay ✍️\n\nA great academic essay consists of three main components:\n\n1. **Introduction (10-15% of length):**\n   - Hook to engage the reader.\n   - Background context.\n   - **Thesis statement:** Clear, concise stance or main argument.\n2. **Body Paragraphs (3-4 paragraphs, 70-80%):**\n   - **Topic Sentence:** Introduce the central idea of the paragraph.\n   - **Evidence & Examples:** Facts, textual citations, or real-world statistics.\n   - **Analysis:** Explain *why* this evidence proves your thesis.\n   - **Transition:** Smooth connection to the next paragraph.\n3. **Conclusion (10-15%):**\n   - Restate the thesis in fresh words.\n   - Synthesize major arguments.\n   - Final takeaway or forward-looking thought.";
} elseif (str_contains($pLower, 'assignment') || str_contains($pLower, 'due') || str_contains($pLower, 'homework')) {
    $stAsgn = $pdo->query("
        SELECT a.title, a.due_date, s.name as subject_name, a.max_marks
        FROM assignments a
        JOIN class_subjects cs ON cs.id = a.class_subject_id
        JOIN subjects s ON s.id = cs.subject_id
        ORDER BY a.due_date ASC
        LIMIT 4
    ")->fetchAll();

    $reply = "### Your Active Academic Assignments 📋\n\nHere are the assignments on file for your class:\n\n";
    foreach ($stAsgn as $a) {
        $reply .= "- **{$a['title']}** ({$a['subject_name']}) &mdash; Due: **{$a['due_date']}** (Max Marks: {$a['max_marks']})\n";
    }
    $reply .= "\n*Suggestion:* Prioritize assignments with upcoming due dates and review feedback from previous submissions.";
} else {
    $reply = "### Hello, {$user['name']}! 👋\n\nI am **CASPA AI**, your dedicated educational assistant inside EduNexa School OS.\n\nI can assist you with:\n- **Subject Clarifications:** Step-by-step explanations in Mathematics, Science, and English.\n- **Exam & Assessment Prep:** Practice questions, study schedules, and concept breakdowns.\n- **Assignment Organization:** Writing structure, lab report guidelines, and problem-solving tips.\n\n*Try asking:*\n- *\"How do I factor polynomials?\"*\n- *\"Explain the stages of photosynthesis\"*\n- *\"What assignments are due this week?\"*\n- *\"Give me a guide on writing an essay conclusion\"*";
}

$setupNote = "\n\n---\n*💡 Note for Administrator: To enable live Google Gemini AI generative answers, add `define('GEMINI_API_KEY', 'your-api-key');` in `config/config.php`.*";

json_ok([
    'reply'  => $reply . $setupNote,
    'source' => 'caspa-knowledge-engine'
]);
