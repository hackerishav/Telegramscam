<?php
// --- BOT CONFIGURATION ---
$botToken = getenv('BOT_TOKEN') ?: 'YOUR_TELEGRAM_BOT_TOKEN';
$apiUrl = "https://api.telegram.org/bot" . $botToken;

// --- FILE-BASED STORAGE CONFIGURATION ---
$dataDir = __DIR__ . '/data';
$usersFile = $dataDir . '/users.json';
$tournamentsFile = $dataDir . '/tournaments.json';

// Initialize data files if they don't exist
initializeDataFiles();

// --- GET TELEGRAM UPDATE ---
$input = file_get_contents('php://input');
$update = json_decode($input, true);

// Log the update for debugging
file_put_contents('error.log', date('Y-m-d H:i:s') . " - Update: " . $input . "\n", FILE_APPEND);

if (isset($update['message'])) {
    $chatId = $update['message']['chat']['id'];
    $messageText = $update['message']['text'];
    $userId = $update['message']['from']['id'];
    $username = isset($update['message']['from']['username']) ? $update['message']['from']['username'] : '';

    // Check if user exists, if not, create a new one
    $users = getUsers();
    if (!isset($users[$userId])) {
        $users[$userId] = [
            'telegram_id' => $userId,
            'username' => $username,
            'balance' => 0,
            'created_at' => date('Y-m-d H:i:s')
        ];
        saveUsers($users);
    }

    if ($messageText == '/start') {
        sendMainMenu($chatId);
    } else {
        // Handle other text messages
        handleTextMessage($chatId, $messageText, $userId);
    }
} elseif (isset($update['callback_query'])) {
    $chatId = $update['callback_query']['message']['chat']['id'];
    $callbackData = $update['callback_query']['data'];
    $userId = $update['callback_query']['from']['id'];

    $userBalance = getUserBalance($userId);

    // --- HANDLE CALLBACK QUERIES ---
    switch ($callbackData) {
        case 'freefire':
        case 'bgmi':
        case 'minecraft':
            handleGameSelection($chatId, $userId, $callbackData, $userBalance);
            break;
        case 'add_money':
            sendAddMoneyMenu($chatId);
            break;
        case 'add_10':
        case 'add_20':
        case 'add_50':
        case 'add_100':
        case 'add_500':
            $amount = (int) substr($callbackData, 4);
            updateUserBalance($userId, $userBalance + $amount);
            sendMessage($chatId, "💰 Amount of {$amount} INR has been added to your account.");
            sendMainMenu($chatId);
            break;
        case 'check_balance':
            sendMessage($chatId, "💰 Your current balance is: {$userBalance} INR");
            sendMainMenu($chatId);
            break;
        case 'main_menu':
            sendMainMenu($chatId);
            break;
        default:
            // Handle unknown callback data
            sendMessage($chatId, "❌ Unknown action. Please try again.");
            sendMainMenu($chatId);
            break;
    }
    
    // Answer the callback query to remove loading state
    answerCallbackQuery($update['callback_query']['id']);
}

// Set proper content type for webhook
header('Content-Type: application/json');
echo json_encode(['status' => 'success']);

// --- BOT FUNCTIONS ---

function sendMainMenu($chatId) {
    $keyboard = [
        'inline_keyboard' => [
            [['text' => '🔥 Freefire Max', 'callback_data' => 'freefire']],
            [['text' => '🛡️ Bgmi', 'callback_data' => 'bgmi']],
            [['text' => '🧱 Minecraft', 'callback_data' => 'minecraft']],
            [['text' => '💵 Add Money', 'callback_data' => 'add_money']],
            [['text' => '💰 Check Balance', 'callback_data' => 'check_balance']]
        ]
    ];
    $encodedKeyboard = json_encode($keyboard);
    $text = "🎮 Welcome to Game Tournament Bot!\n\nPlease select a game to play or add money to your account.\n\n💡 Each match costs 5 INR.";
    sendMessage($chatId, $text, $encodedKeyboard);
}

function handleGameSelection($chatId, $userId, $game, $userBalance) {
    $matchFee = 5;
    if ($userBalance >= $matchFee) {
        $newBalance = $userBalance - $matchFee;
        updateUserBalance($userId, $newBalance);

        // Get tournament details
        $tournaments = getTournaments();
        $gameName = ucfirst($game);
        if ($game == 'freefire') $gameName = 'Freefire Max';
        
        $tournament = $tournaments[$game] ?? [
            'tournament_code' => 'DEFAULT123',
            'password' => 'defaultpass'
        ];

        $text = "🎯 Payment Successful!\n";
        $text .= "💰 Your new balance is: {$newBalance} INR\n\n";
        $text .= "🎮 Game: " . ucfirst($gameName) . "\n";
        $text .= "🔑 Tournament Code: " . $tournament['tournament_code'] . "\n";
        $text .= "🔒 Password: " . $tournament['password'] . "\n\n";
        $text .= "✅ Join the tournament using the above details. Good luck! 🍀";
        
        sendMessage($chatId, $text);
        
        // Send main menu after a delay
        sleep(1);
        sendMainMenu($chatId);
    } else {
        $text = "❌ Insufficient Funds!\n\n";
        $text .= "💰 Your current balance is: {$userBalance} INR\n";
        $text .= "🎮 Match fee: {$matchFee} INR\n\n";
        $text .= "Please add money to play games.";
        
        sendMessage($chatId, $text);
        
        // Offer to add money
        $keyboard = [
            'inline_keyboard' => [
                [['text' => '💵 Add Money Now', 'callback_data' => 'add_money']],
                [['text' => '↩️ Back to Main Menu', 'callback_data' => 'main_menu']]
            ]
        ];
        $encodedKeyboard = json_encode($keyboard);
        sendMessage($chatId, "Would you like to add money to your account?", $encodedKeyboard);
    }
}

function sendAddMoneyMenu($chatId) {
    global $apiUrl;
    // Replace with your actual QR code URL
    $qrCodeUrl = 'https://ik.imagekit.io/hgwrii1ua/IMG_20251107_140714.jpg?updatedAt=1762504796836';

    $keyboard = [
        'inline_keyboard' => [
            [['text' => '10 INR', 'callback_data' => 'add_10'], ['text' => '20 INR', 'callback_data' => 'add_20']],
            [['text' => '50 INR', 'callback_data' => 'add_50'], ['text' => '100 INR', 'callback_data' => 'add_100']],
            [['text' => '500 INR', 'callback_data' => 'add_500']],
            [['text' => '↩️ Back to Main Menu', 'callback_data' => 'main_menu']]
        ]
    ];
    $encodedKeyboard = json_encode($keyboard);

    $params = [
        'chat_id' => $chatId,
        'photo' => $qrCodeUrl,
        'caption' => "💰 Add Money to Your Account\n\n1. Scan the QR code above to make payment\n2. After payment, select the amount you paid\n3. Your balance will be updated instantly\n\nSupported payment methods: UPI, PayTM, PhonePe, Google Pay",
        'reply_markup' => $encodedKeyboard
    ];
    
    $url = $apiUrl . '/sendPhoto?' . http_build_query($params);
    $result = file_get_contents($url);
    
    // Log the result for debugging
    file_put_contents('error.log', date('Y-m-d H:i:s') . " - SendPhoto Result: " . $result . "\n", FILE_APPEND);
}

function sendMessage($chatId, $text, $replyMarkup = null) {
    global $apiUrl;
    $params = [
        'chat_id' => $chatId, 
        'text' => $text,
        'parse_mode' => 'HTML'
    ];
    
    if ($replyMarkup) {
        $params['reply_markup'] = $replyMarkup;
    }
    
    $url = $apiUrl . '/sendMessage?' . http_build_query($params);
    $result = file_get_contents($url);
    
    // Log the result for debugging
    file_put_contents('error.log', date('Y-m-d H:i:s') . " - SendMessage Result: " . $result . "\n", FILE_APPEND);
    
    return $result;
}

function answerCallbackQuery($callbackQueryId) {
    global $apiUrl;
    $params = [
        'callback_query_id' => $callbackQueryId
    ];
    
    $url = $apiUrl . '/answerCallbackQuery?' . http_build_query($params);
    file_get_contents($url);
}

function handleTextMessage($chatId, $messageText, $userId) {
    $userBalance = getUserBalance($userId);
    
    switch (strtolower($messageText)) {
        case '/balance':
            sendMessage($chatId, "💰 Your current balance is: {$userBalance} INR");
            sendMainMenu($chatId);
            break;
        case '/help':
            $helpText = "🤖 Game Tournament Bot Help\n\n";
            $helpText .= "Available Commands:\n";
            $helpText .= "/start - Start the bot and show main menu\n";
            $helpText .= "/balance - Check your current balance\n";
            $helpText .= "/help - Show this help message\n\n";
            $helpText .= "How to play:\n";
            $helpText .= "1. Add money to your account\n";
            $helpText .= "2. Select a game to play\n";
            $helpText .= "3. Each match costs 5 INR\n";
            $helpText .= "4. Get tournament code and password\n";
            $helpText .= "5. Join and enjoy!";
            
            sendMessage($chatId, $helpText);
            break;
        default:
            // For any other text, show main menu
            sendMainMenu($chatId);
            break;
    }
}

// --- DATA STORAGE FUNCTIONS ---

function initializeDataFiles() {
    global $dataDir, $usersFile, $tournamentsFile;
    
    // Create data directory if it doesn't exist
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0755, true);
    }
    
    // Initialize users file
    if (!file_exists($usersFile)) {
        file_put_contents($usersFile, json_encode([]));
    }
    
    // Initialize tournaments file with sample data
    if (!file_exists($tournamentsFile)) {
        $sampleTournaments = [
            'freefire' => [
                'tournament_code' => 'FF2024XYZ',
                'password' => 'freefire123',
                'game_name' => 'Freefire Max'
            ],
            'bgmi' => [
                'tournament_code' => 'BGMI2024ABC',
                'password' => 'bgmi456',
                'game_name' => 'BGMI'
            ],
            'minecraft' => [
                'tournament_code' => 'MC2024DEF',
                'password' => 'minecraft789',
                'game_name' => 'Minecraft'
            ]
        ];
        file_put_contents($tournamentsFile, json_encode($sampleTournaments, JSON_PRETTY_PRINT));
    }
    
    // Set proper permissions
    if (file_exists($usersFile)) {
        chmod($usersFile, 0666);
    }
    if (file_exists($tournamentsFile)) {
        chmod($tournamentsFile, 0666);
    }
}

function getUsers() {
    global $usersFile;
    if (!file_exists($usersFile)) {
        initializeDataFiles();
    }
    $data = file_get_contents($usersFile);
    return json_decode($data, true) ?: [];
}

function saveUsers($users) {
    global $usersFile;
    file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT));
}

function getTournaments() {
    global $tournamentsFile;
    if (!file_exists($tournamentsFile)) {
        initializeDataFiles();
    }
    $data = file_get_contents($tournamentsFile);
    return json_decode($data, true) ?: [];
}

function getUserBalance($userId) {
    $users = getUsers();
    return isset($users[$userId]) ? $users[$userId]['balance'] : 0;
}

function updateUserBalance($userId, $newBalance) {
    $users = getUsers();
    if (isset($users[$userId])) {
        $users[$userId]['balance'] = $newBalance;
        $users[$userId]['updated_at'] = date('Y-m-d H:i:s');
        saveUsers($users);
        
        // Log balance update
        file_put_contents('error.log', date('Y-m-d H:i:s') . " - Balance updated for user {$userId}: {$newBalance} INR\n", FILE_APPEND);
    }
}

// Function to manually set webhook (can be called via browser)
if (isset($_GET['setwebhook'])) {
    $webhookUrl = $_GET['url'] ?? '';
    if ($webhookUrl) {
        $setWebhookUrl = "https://api.telegram.org/bot{$botToken}/setWebhook?url=" . urlencode($webhookUrl);
        $result = file_get_contents($setWebhookUrl);
        echo "Webhook set: " . $result;
    } else {
        echo "Please provide URL parameter: ?setwebhook&url=YOUR_WEBHOOK_URL";
    }
    exit;
}

// Function to get webhook info (can be called via browser)
if (isset($_GET['getwebhookinfo'])) {
    $webhookInfoUrl = "https://api.telegram.org/bot{$botToken}/getWebhookInfo";
    $result = file_get_contents($webhookInfoUrl);
    echo "Webhook info: " . $result;
    exit;
}

// Function to delete webhook (can be called via browser)
if (isset($_GET['deletewebhook'])) {
    $deleteWebhookUrl = "https://api.telegram.org/bot{$botToken}/deleteWebhook";
    $result = file_get_contents($deleteWebhookUrl);
    echo "Webhook deleted: " . $result;
    exit;
}

?>
