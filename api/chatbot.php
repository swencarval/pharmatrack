<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $secure,
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();

function chatbotRespond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function chatbotReply(string $text, array $extra = []): array
{
    return array_merge(['text' => $text], $extra);
}

function chatbotLower(string $text): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

function chatbotLength(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

function chatbotLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && is_int($_SESSION['user_id']);
}

function chatbotLoginReply(): array
{
    return chatbotReply(
        'Please log in to view your personal cart, orders, or support requests.',
        ['links' => [['label' => 'Log in', 'href' => 'login.html']]]
    );
}

function chatbotMedicineCards(
    PDO $pdo,
    string $search,
    ?string $category = null,
    bool $availableOnly = false
): array
{
    $availabilityJoin = $availableOnly
        ? 'JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
           JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
           AND p.status = \'active\' AND pm.quantity > 0'
        : 'LEFT JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
           LEFT JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id';
    $sql = 'SELECT m.medicine_id, m.medicine_name, m.category, m.description,
                   m.manufacturer, m.dosage_form, m.strength, m.image, m.price AS catalogue_price,
                   m.requires_prescription,
                   MIN(CASE WHEN p.status = \'active\' THEN pm.price END) AS pharmacy_price,
                   COALESCE(SUM(CASE WHEN p.status = \'active\' THEN pm.quantity ELSE 0 END), 0) AS stock,
                   COUNT(DISTINCT CASE WHEN p.status = \'active\' THEN p.pharmacy_id END) AS pharmacy_count
            FROM medicines m
            ' . $availabilityJoin . '
            WHERE m.is_active = 1';
    $params = [];

    if ($search !== '') {
        $sql .= ' AND (
                    m.medicine_name LIKE :search_name
                    OR m.category LIKE :search_category
                    OR m.description LIKE :search_description
                    OR m.manufacturer LIKE :search_manufacturer
                    OR m.dosage_form LIKE :search_dosage
                    OR m.strength LIKE :search_strength
                  )';
        $params['search_name'] = '%' . $search . '%';
        $params['search_category'] = '%' . $search . '%';
        $params['search_description'] = '%' . $search . '%';
        $params['search_manufacturer'] = '%' . $search . '%';
        $params['search_dosage'] = '%' . $search . '%';
        $params['search_strength'] = '%' . $search . '%';
    }
    if ($category !== null) {
        $sql .= ' AND m.category = :category';
        $params['category'] = $category;
    }

    $sql .= ' GROUP BY m.medicine_id, m.medicine_name, m.category, m.description,
                       m.manufacturer, m.dosage_form, m.strength, m.image, m.price,
                       m.requires_prescription
              ORDER BY m.medicine_name
              LIMIT ' . ($availableOnly ? '50' : '5');
    $query = $pdo->prepare($sql);
    $query->execute($params);
    $rows = $query->fetchAll();

    $pharmaciesByMedicine = [];
    if ($rows) {
        $medicineIds = array_map(static function (array $medicine): int {
            return (int)$medicine['medicine_id'];
        }, $rows);
        $placeholders = implode(',', array_fill(0, count($medicineIds), '?'));
        $pharmacyQuery = $pdo->prepare(
            'SELECT pm.medicine_id, p.name, p.address, p.phone, pm.price, pm.quantity
             FROM pharmacy_medicines pm
             JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
             WHERE p.status = \'active\'
               AND pm.medicine_id IN (' . $placeholders . ')
               ' . ($availableOnly ? 'AND pm.quantity > 0' : '') . '
             ORDER BY p.name'
        );
        $pharmacyQuery->execute($medicineIds);
        foreach ($pharmacyQuery->fetchAll() as $pharmacy) {
            $medicineId = (int)$pharmacy['medicine_id'];
            unset($pharmacy['medicine_id']);
            $pharmaciesByMedicine[$medicineId][] = $pharmacy;
        }
    }

    $cards = [];
    foreach ($rows as $medicine) {
        $stock = (int)$medicine['stock'];
        $prescription = (bool)$medicine['requires_prescription'];
        if ($prescription) {
            $badge = ['text' => 'Prescription required', 'cls' => 'pt-low'];
        } elseif ($stock < 1) {
            $badge = ['text' => 'Out of stock', 'cls' => 'pt-out'];
        } elseif ($stock <= 10) {
            $badge = ['text' => 'Low stock', 'cls' => 'pt-low'];
        } else {
            $badge = ['text' => 'In stock', 'cls' => 'pt-ok'];
        }

        $lines = [
            'Category: ' . $medicine['category'],
            'Manufacturer: ' . ($medicine['manufacturer'] ?: 'Not provided'),
            'Dosage form: ' . ($medicine['dosage_form'] ?: 'Not provided'),
            'Strength: ' . ($medicine['strength'] ?: 'Not provided'),
            'Description: ' . ($medicine['description'] ?: 'Not provided'),
            $medicine['image'] ? 'Image: ' . $medicine['image'] : null,
            $medicine['pharmacy_price'] === null && $medicine['catalogue_price'] === null
                ? 'Price: unavailable'
                : ($medicine['pharmacy_price'] !== null
                    ? 'Lowest price at active pharmacies: ₹'
                    : 'Catalogue price: ₹') . number_format(
                    (float)($medicine['pharmacy_price'] ?? $medicine['catalogue_price']),
                    2
                ),
            'Prescription required: ' . ($prescription ? 'Yes' : 'No'),
            'Stock across active pharmacies: ' . $stock,
            'Active pharmacies: ' . (int)$medicine['pharmacy_count'],
        ];
        foreach ($pharmaciesByMedicine[(int)$medicine['medicine_id']] ?? [] as $pharmacy) {
            $lines[] = $pharmacy['name']
                . ' — ₹' . number_format((float)$pharmacy['price'], 2)
                . ', stock: ' . (int)$pharmacy['quantity']
                . ', address: ' . $pharmacy['address']
                . ', phone: ' . $pharmacy['phone'];
        }
        $lines = array_values(array_filter($lines, static function (?string $line): bool {
            return $line !== null;
        }));
        $cards[] = [
            'title' => $medicine['medicine_name'],
            'badge' => $badge,
            'lines' => $lines,
        ];
    }

    return $cards;
}

function chatbotMedicineNameChips(PDO $pdo): array
{
    $query = $pdo->query(
        'SELECT DISTINCT m.medicine_name
         FROM medicines m
         JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
         JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
         WHERE m.is_active = 1 AND p.status = \'active\' AND pm.quantity > 0
         ORDER BY m.medicine_name
         LIMIT 5'
    );
    return array_map(static function (array $row): string {
        return $row['medicine_name'];
    }, $query->fetchAll());
}

function chatbotFaqReply(PDO $pdo, string $message, bool $listFaqs = false): ?array
{
    $query = $pdo->query(
        'SELECT question, answer
         FROM chatbot_faqs
         WHERE is_active = 1
         ORDER BY category, faq_id
         LIMIT 100'
    );
    $faqs = $query->fetchAll();

    if ($listFaqs) {
        return chatbotReply(
            $faqs ? 'Choose a common question:' : 'There are no FAQs available yet.',
            ['chips' => array_map(static function (array $faq): string {
                return $faq['question'];
            }, array_slice($faqs, 0, 12))]
        );
    }

    $normalizedMessage = chatbotLower(trim($message));
    $bestFaq = null;
    $bestScore = 0;
    $stopWords = [
        'about', 'also', 'and', 'are', 'can', 'could', 'did', 'do', 'does', 'for',
        'from', 'help', 'how', 'i', 'in', 'is', 'it', 'me', 'my', 'need', 'of',
        'please', 'the', 'to', 'want', 'what', 'when', 'where', 'which', 'who',
        'why', 'with', 'would', 'you', 'your',
    ];
    foreach ($faqs as $faq) {
        $question = chatbotLower(trim($faq['question']));
        if ($question === $normalizedMessage) {
            return chatbotReply($faq['answer'], ['chips' => ['FAQs']]);
        }

        $tokens = preg_split('/[^\p{L}\p{N}]+/u', $normalizedMessage, -1, PREG_SPLIT_NO_EMPTY);
        $score = 0;
        foreach (array_unique($tokens ?: []) as $token) {
            if (!in_array($token, $stopWords, true)
                && chatbotLength($token) >= 3
                && stripos($question, $token) !== false) {
                $score++;
            }
        }
        if ($score > $bestScore) {
            $bestScore = $score;
            $bestFaq = $faq;
        }
    }

    if ($bestFaq && $bestScore > 0) {
        return chatbotReply($bestFaq['answer'], ['chips' => ['FAQs']]);
    }
    return null;
}

function chatbotOrderReply(PDO $pdo, string $message): array
{
    if (!chatbotLoggedIn()) {
        return chatbotLoginReply();
    }

    $userId = $_SESSION['user_id'];
    $orderNumber = '';
    if (preg_match('/\bPT[A-Z0-9-]{1,22}\b/i', $message, $matches)) {
        $orderNumber = strtoupper($matches[0]);
    }

    $sql = 'SELECT order_id, order_number, DATE(order_date) AS order_date, order_status,
                   payment_method, payment_status, total_amount, pharmacy_name, expected_delivery
            FROM orders
            WHERE user_id = :user_id';
    $params = ['user_id' => $userId];
    if ($orderNumber !== '') {
        $sql .= ' AND order_number = :order_number';
        $params['order_number'] = $orderNumber;
    }
    $sql .= ' ORDER BY order_date DESC LIMIT 5';
    $query = $pdo->prepare($sql);
    $query->execute($params);
    $orders = $query->fetchAll();

    if (!$orders) {
        return chatbotReply($orderNumber !== ''
            ? 'I could not find that order in your account.'
            : 'There are no orders in your account yet.', [
                'links' => [['label' => 'My Orders', 'href' => 'order.html#/orders']],
            ]);
    }

    $cards = [];
    foreach ($orders as $order) {
        $itemsQuery = $pdo->prepare(
            'SELECT medicine_name, quantity, unit_price
             FROM order_items
             WHERE order_id = :order_id
             ORDER BY order_item_id'
        );
        $itemsQuery->execute(['order_id' => $order['order_id']]);
        $itemLines = [];
        foreach ($itemsQuery->fetchAll() as $item) {
            $itemLines[] = $item['medicine_name'] . ' ×' . (int)$item['quantity']
                . ' — ₹' . number_format((float)$item['unit_price'], 2) . ' each';
        }

        $cards[] = [
            'title' => $order['order_number'],
            'badge' => [
                'text' => $order['order_status'],
                'cls' => $order['order_status'] === 'Delivered' ? 'pt-ok' : 'pt-low',
            ],
            'lines' => array_values(array_filter([
                'Date: ' . $order['order_date'],
                'Payment: ' . $order['payment_method'] . ' (' . $order['payment_status'] . ')',
                'Total: ₹' . number_format((float)$order['total_amount'], 2),
                $order['pharmacy_name'] ? 'Pharmacy: ' . $order['pharmacy_name'] : null,
                $order['expected_delivery'] ? 'Expected delivery: ' . $order['expected_delivery'] : null,
            ], $itemLines)),
        ];
    }
    return chatbotReply(
        $orderNumber !== '' ? 'Here is the order in your account:' : 'Here are your latest orders:',
        ['cards' => $cards, 'links' => [['label' => 'My Orders', 'href' => 'order.html#/orders']]]
    );
}

function chatbotCartReply(PDO $pdo): array
{
    if (!chatbotLoggedIn()) {
        return chatbotLoginReply();
    }

    $query = $pdo->prepare(
        'SELECT m.medicine_name, c.quantity
         FROM cart c
         JOIN medicines m ON m.medicine_id = c.medicine_id
         WHERE c.user_id = :user_id AND m.is_active = 1
         ORDER BY c.added_at DESC
         LIMIT 8'
    );
    $query->execute(['user_id' => $_SESSION['user_id']]);
    $items = $query->fetchAll();
    if (!$items) {
        return chatbotReply('Your cart is empty.', [
            'links' => [['label' => 'Browse medicines', 'href' => 'home.html#medicines']],
        ]);
    }

    $cards = [];
    foreach ($items as $item) {
        $cards[] = [
            'title' => $item['medicine_name'],
            'lines' => ['Quantity: ' . (int)$item['quantity']],
        ];
    }
    return chatbotReply('Here are the items currently in your cart:', [
        'cards' => $cards,
        'links' => [['label' => 'Open cart', 'href' => 'home.html?cart=open']],
    ]);
}

function chatbotWishlistReply(PDO $pdo): array
{
    if (!chatbotLoggedIn()) {
        return chatbotLoginReply();
    }

    $query = $pdo->prepare(
        'SELECT m.medicine_name, m.category, m.strength, m.manufacturer,
                m.requires_prescription
         FROM wishlist_items wi
         JOIN medicines m ON m.medicine_id = wi.medicine_id
         WHERE wi.user_id = :user_id
         ORDER BY wi.created_at DESC
         LIMIT 8'
    );
    $query->execute(['user_id' => $_SESSION['user_id']]);
    $items = $query->fetchAll();
    if (!$items) {
        return chatbotReply('Your wishlist is empty.', [
            'links' => [['label' => 'Browse medicines', 'href' => 'home.html#medicines']],
        ]);
    }

    $cards = [];
    foreach ($items as $item) {
        $lines = [
            'Category: ' . $item['category'],
            $item['strength'] ? 'Strength: ' . $item['strength'] : null,
            $item['manufacturer'] ? 'Manufacturer: ' . $item['manufacturer'] : null,
            'Prescription required: ' . ((bool)$item['requires_prescription'] ? 'Yes' : 'No'),
        ];
        $cards[] = [
            'title' => $item['medicine_name'],
            'lines' => array_values(array_filter($lines)),
        ];
    }
    return chatbotReply('Here are the medicines in your wishlist:', [
        'cards' => $cards,
        'links' => [['label' => 'Open wishlist', 'href' => 'wishlist.html']],
    ]);
}

function chatbotSupportReply(PDO $pdo): array
{
    if (!chatbotLoggedIn()) {
        return chatbotLoginReply();
    }

    $query = $pdo->prepare(
        'SELECT ticket_id, subject, status, admin_reply, updated_at
         FROM support_tickets
         WHERE user_id = :user_id
         ORDER BY updated_at DESC
         LIMIT 5'
    );
    $query->execute(['user_id' => $_SESSION['user_id']]);
    $tickets = $query->fetchAll();
    if (!$tickets) {
        return chatbotReply('There are no support requests in your account yet.', [
            'links' => [['label' => 'Customer Support', 'href' => 'account.html']],
        ]);
    }

    $cards = [];
    foreach ($tickets as $ticket) {
        $lines = ['Updated: ' . $ticket['updated_at']];
        if ($ticket['admin_reply'] !== null && $ticket['admin_reply'] !== '') {
            $lines[] = 'Team reply: ' . $ticket['admin_reply'];
        }
        $cards[] = [
            'title' => 'Ticket #' . (int)$ticket['ticket_id'] . ': ' . $ticket['subject'],
            'badge' => [
                'text' => $ticket['status'],
                'cls' => in_array($ticket['status'], ['Resolved', 'Closed'], true) ? 'pt-ok' : 'pt-low',
            ],
            'lines' => $lines,
        ];
    }
    return chatbotReply('Here are your latest support requests:', ['cards' => $cards]);
}

function chatbotHandle(PDO $pdo, string $message): array
{
    $text = chatbotLower(trim($message));

    if (preg_match('/\b(dose|dosage|overdose|how much|how many tablets|can i take|should i take|how often|how long|take .*(tablets?|pills?|capsules?)|pregnan\w*|breastfeed\w*|side effects?|interact\w*|prescri\w*|diagnos\w*|symptoms?|children|baby|infant)\b/u', $text)) {
        return chatbotReply(
            'I can’t provide medical advice, dosage, or treatment recommendations. Please ask a doctor or pharmacist. I can help check catalogue information.',
            ['chips' => ['Available medicines', 'Pharmacy Finder']]
        );
    }

    if (preg_match('/^(hi|hello|hey|namaste|good morning|good afternoon|good evening)\b/u', $text)) {
        return chatbotReply(
            'Hi! I can look up current medicine availability and pharmacy listings, answer site FAQs, and—when you are logged in—show your cart, order status, and support requests.',
            ['chips' => ['Available medicines', 'Category Search', 'Pharmacy Finder', 'Order Assistance', 'FAQs']]
        );
    }

    if (preg_match('/\b(thanks|thank you)\b/u', $text)) {
        return chatbotReply('You’re welcome! What else can I help you find?');
    }

    $exactFaqQuery = $pdo->prepare(
        'SELECT answer
         FROM chatbot_faqs
         WHERE is_active = 1 AND LOWER(question) = LOWER(:question)
         LIMIT 1'
    );
    $exactFaqQuery->execute(['question' => $message]);
    $exactFaq = $exactFaqQuery->fetchColumn();
    if ($exactFaq !== false) {
        return chatbotReply((string)$exactFaq, ['chips' => ['FAQs']]);
    }

    if (preg_match('/\b(faqs|faq|common questions)\b/u', $text) && !preg_match('/\b(how|what|where|when|why)\b/u', $text)) {
        return chatbotFaqReply($pdo, $message, true) ?? chatbotReply('FAQs are not available right now.');
    }

    if (preg_match('/\b(cart|basket)\b/u', $text)) {
        return chatbotCartReply($pdo);
    }
    if (preg_match('/\b(wishlist|wish list|saved medicines|saved items)\b/u', $text)) {
        return chatbotWishlistReply($pdo);
    }
    if (preg_match('/\b(support request|support ticket|support query|customer support)\b/u', $text)) {
        return chatbotSupportReply($pdo);
    }
    if (preg_match('/\b(order|orders|tracking|track|delivery|deliveries)\b/u', $text)) {
        return chatbotOrderReply($pdo, $message);
    }

    if (preg_match('/\b(pharmacy|pharmacies|chemist|store|stores|nearby|near me)\b/u', $text)) {
        $query = $pdo->query(
            'SELECT name, address, phone
             FROM pharmacies
             WHERE status = \'active\'
             ORDER BY name
             LIMIT 8'
        );
        $cards = [];
        foreach ($query->fetchAll() as $pharmacy) {
            $cards[] = [
                'title' => $pharmacy['name'],
                'lines' => ['Address: ' . $pharmacy['address'], 'Phone: ' . $pharmacy['phone']],
            ];
        }
        return chatbotReply(
            $cards ? 'Here are active pharmacy listings. Please call to confirm current availability:' : 'No active pharmacies are listed right now.',
            ['cards' => $cards, 'links' => [['label' => 'Open store finder', 'href' => 'home.html#stores']]]
        );
    }

    if (preg_match('/\b(available|in stock)\s+(medicines?|drugs?)\b/u', $text)
        || preg_match('/\b(medicines?|drugs?)\s+(available|in stock)\b/u', $text)
        || preg_match('/\b(show|list|find)\s+(all\s+)?(available|in stock)\s+(medicines?|drugs?)\b/u', $text)) {
        $cards = chatbotMedicineCards($pdo, '', null, true);
        return chatbotReply(
            $cards
                ? 'These medicines have a positive stock quantity at an active pharmacy:'
                : 'No active medicines currently have stock listed at active pharmacies.',
            [
                'cards' => $cards,
                'links' => [['label' => 'Browse medicines', 'href' => 'home.html#medicines']],
            ]
        );
    }

    if (preg_match('/\b(category|categories)\b/u', $text) || $text === 'category search') {
        $query = $pdo->query(
            'SELECT DISTINCT category
             FROM medicines
             WHERE is_active = 1
             ORDER BY category
             LIMIT 20'
        );
        $categories = array_map(static function (array $row): string {
            return $row['category'];
        }, $query->fetchAll());
        return chatbotReply(
            $categories ? 'Choose a category to see current catalogue entries:' : 'No medicine categories are available right now.',
            ['chips' => $categories]
        );
    }

    $categoryQuery = $pdo->prepare(
        'SELECT DISTINCT category
         FROM medicines
         WHERE is_active = 1 AND LOWER(category) = LOWER(:category)
         LIMIT 1'
    );
    $categoryQuery->execute(['category' => $message]);
    $selectedCategory = $categoryQuery->fetchColumn();
    if ($selectedCategory !== false) {
        $cards = chatbotMedicineCards($pdo, '', (string)$selectedCategory);
        return chatbotReply(
            'Here is the current catalogue in ' . $selectedCategory . ':',
            ['cards' => $cards, 'links' => [['label' => 'Browse medicines', 'href' => 'home.html#medicines']]]
        );
    }

    if (preg_match('/\b(stock|availability|available|price|medicine|medicines)\b/u', $text)
        || $text === 'stock checker') {
        $search = preg_replace(
            '/\b(what|which|is|are|the|price|cost|of|for|stock|availability|available|medicine|medicines|check|checker|show|find|please|do you have|in stock|details?|information|info|tell|me|about|give|manufacturer|strength|dosage|description|category)\b/u',
            ' ',
            $text
        );
        $search = trim(preg_replace('/\s+/u', ' ', (string)$search), " \t\n\r\0\x0B?.,!");

        if ($search === '') {
            return chatbotReply('Type a medicine name and I’ll check the live catalogue.', [
                'chips' => chatbotMedicineNameChips($pdo),
            ]);
        }
        $cards = chatbotMedicineCards($pdo, $search);
        if (!$cards) {
            return chatbotReply('I could not find an active medicine matching that search. Try another name or browse the catalogue.', [
                'links' => [['label' => 'Browse medicines', 'href' => 'home.html#medicines']],
            ]);
        }
        return chatbotReply('Here is the current catalogue information I found:', [
            'cards' => $cards,
            'links' => [['label' => 'Browse medicines', 'href' => 'home.html#medicines']],
            'note' => 'Availability can change. A listed item is not medical advice or a prescription confirmation.',
        ]);
    }

    $directSearch = preg_replace(
        '/\b(what|which|is|are|the|price|cost|of|for|stock|availability|available|medicine|medicines|check|checker|show|find|please|do|you|have|in|want|need|tell|me|about|details?|information|info|i|am|looking|search|can|could|give|manufacturer|strength|dosage|description|category)\b/u',
        ' ',
        $text
    );
    $directSearch = trim(preg_replace('/\s+/u', ' ', (string)$directSearch), " \t\n\r\0\x0B?.,!");
    if ($directSearch !== '') {
        $cards = chatbotMedicineCards($pdo, $directSearch);
        if ($cards) {
            return chatbotReply('Here is the current catalogue information I found:', [
                'cards' => $cards,
                'links' => [['label' => 'Browse medicines', 'href' => 'home.html#medicines']],
                'note' => 'Availability can change. A listed item is not medical advice or a prescription confirmation.',
            ]);
        }
    }

    $faq = chatbotFaqReply($pdo, $message);
    if ($faq !== null) {
        return $faq;
    }

    return chatbotReply(
        'I could not match that to a question yet. I can help with medicine prices and stock, pharmacies, FAQs, or your cart, orders, and support requests when you are logged in.',
        ['chips' => ['Available medicines', 'Pharmacy Finder', 'Order Assistance', 'FAQs']]
    );
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    chatbotRespond(405, ['message' => 'Method not allowed.']);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== 0) {
    chatbotRespond(415, ['message' => 'Send chatbot messages as application/json.']);
}

try {
    $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    chatbotRespond(400, ['message' => 'Request body must contain valid JSON.']);
}
if (!is_array($input) || !isset($input['message']) || !is_string($input['message'])) {
    chatbotRespond(400, ['message' => 'Provide a message as a string.']);
}

$message = trim($input['message']);
if ($message === '' || chatbotLength($message) > 500) {
    chatbotRespond(422, ['field' => 'message', 'message' => 'Message must contain between 1 and 500 characters.']);
}

try {
    require __DIR__ . '/db.php';
    if (chatbotLoggedIn()) {
        $activeUser = $pdo->prepare(
            'SELECT user_id
             FROM users
             WHERE user_id = :user_id AND account_status = \'active\'
             LIMIT 1'
        );
        $activeUser->execute(['user_id' => $_SESSION['user_id']]);
        if (!$activeUser->fetch()) {
            unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_phone']);
        }
    }
    chatbotRespond(200, chatbotHandle($pdo, $message));
} catch (PDOException $exception) {
    error_log('PharmaTrack chatbot database error: ' . $exception->getMessage());
    chatbotRespond(500, ['message' => 'The chatbot could not access current data. Please try again later.']);
} catch (Throwable $exception) {
    error_log('PharmaTrack chatbot error: ' . $exception->getMessage());
    chatbotRespond(500, ['message' => 'The chatbot is unavailable. Please try again later.']);
}
