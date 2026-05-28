<?php
// api/chatbot.php - AI Chatbot with Gemini Integration
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$message = $input['message'] ?? '';

if (empty($message)) {
    echo json_encode(['error' => 'Message is required']);
    exit;
}

// Load AI Configuration
$aiConfig = require_once(__DIR__ . '/../config/ai.php');
$GEMINI_API_KEY = $aiConfig['gemini']['api_key'];
$GEMINI_ENABLED = $aiConfig['gemini']['enabled'];
$GEMINI_API_URL = $aiConfig['gemini']['base_url'] . '/models/' . $aiConfig['gemini']['model'] . ':generateContent';

// Gemini AI Integration
function getGeminiResponse($message, $apiKey, $apiUrl) {
    // Create the system prompt for TonyComm context
    $systemPrompt = "You are a helpful AI assistant for TonyComm Group Ltd, an internet service provider in Kenya. You help customers with:

- Data usage monitoring and checking usage in their dashboard
- Bill payments via M-Pesa (Paybill 247247), bank transfers, and auto-payment setup
- Technical support for slow internet, router issues, and connectivity problems
- Account management, password changes, and profile updates
- Service plans, upgrades, and new installations
- Contact information: Phone +254110345166, Email support@tonycommgroupltd.com

Always be helpful, professional, and direct customers to human support for complex account-specific issues. Keep responses concise but informative.

Customer message: " . $message;

    $postData = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $systemPrompt]
                ]
            ]
        ],
        'generationConfig' => [
            'temperature' => 0.7,
            'topP' => 0.8,
            'topK' => 40,
            'maxOutputTokens' => 200,
            'stopSequences' => []
        ],
        'safetySettings' => [
            [
                'category' => 'HARM_CATEGORY_HARASSMENT',
                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
            ],
            [
                'category' => 'HARM_CATEGORY_HATE_SPEECH', 
                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
            ],
            [
                'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
            ],
            [
                'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
            ]
        ]
    ];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $apiUrl . '?key=' . $apiKey,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($postData),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => false
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        throw new Exception("Curl error: " . $error);
    }

    if ($httpCode !== 200) {
        throw new Exception("API request failed with status: " . $httpCode);
    }

    $responseData = json_decode($response, true);
    
    if (isset($responseData['candidates'][0]['content']['parts'][0]['text'])) {
        return trim($responseData['candidates'][0]['content']['parts'][0]['text']);
    } else {
        throw new Exception("Invalid API response format");
    }
}

// Fallback responses for when Gemini API is not available
function getFallbackResponse($message) {
    $lowerMessage = strtolower(trim($message));
    
    // TonyComm specific responses
    $responses = [
        // Data Usage
        'data|usage|consumption|limit' => [
            "You can monitor your data usage in real-time through your dashboard. Navigate to the 'Usage' section to see:\n• Current month consumption\n• Daily usage patterns\n• Remaining data allowance\n• Historical usage data",
            "Your data usage is tracked automatically. Check the Usage tab in your dashboard for detailed analytics including peak usage times and data consumption by device."
        ],
        
        // Billing & Payments
        'bill|payment|pay|invoice|mpesa|cost' => [
            "TonyComm offers flexible payment options:\n• M-Pesa: Paybill 4129711\n• Bank Transfer: Contact support for details\n• Auto-payment setup available\n• Payment history in your Billing section",
            "You can pay your bills through the Billing section in your dashboard. We accept M-Pesa, bank transfers, and you can set up automatic payments for convenience."
        ],
        
        // Technical Issues
        'slow|speed|connection|internet|wifi|router|network' => [
            "For internet connectivity issues, try these steps:\n1. Restart your router (unplug for 30 seconds)\n2. Check cable connections\n3. Move closer to the router\n4. Clear your browser cache\n\nIf issues persist, contact technical support at +254110345166",
            "Internet speed can be affected by several factors. First, restart your router and check if you've reached your data limit. For persistent issues, our technical team at +254110345166 can run diagnostics."
        ],
        
        // Account Management
        'password|account|login|profile|security' => [
            "To manage your account:\n• Change password: Profile Settings > Security\n• Update contact info: Profile Settings > Personal Info\n• View account status: Dashboard overview\n\nFor security, never share your login credentials.",
            "Account security is important! You can update your password and personal information in Profile Settings. Enable two-factor authentication for enhanced security."
        ],
        
        // Contact & Support
        'contact|support|help|phone|email|whatsapp' => [
            "Our support team is available 24/7:\n📧 Email: support@tonycommgroupltd.com\n📞 Phone: +254110345166\n💬 WhatsApp: Available through the support page\n\nFor urgent technical issues, calling is fastest.",
            "Need human assistance? Reach out through:\n• Phone: +254110345166 (24/7 technical support)\n• Email: support@tonycommgroupltd.com\n• WhatsApp: Link available on support page"
        ],
        
        // Plans & Packages
        'plan|package|upgrade|downgrade|service|tariff' => [
            "TonyComm offers various internet plans to suit your needs. Contact our sales team to discuss:\n• Speed upgrades\n• Data package changes\n• Business solutions\n• Custom packages\n\nCall +254110345166 for plan consultations.",
            "Looking to change your internet plan? Our team can help you find the perfect package for your usage needs. Contact support to discuss available options and pricing."
        ],
        
        // Installation & Setup
        'install|setup|new|connection|technician' => [
            "New installations are handled by our technical team:\n• Site survey and feasibility check\n• Professional router installation\n• Network optimization\n• Training on dashboard usage\n\nContact +254110345166 to schedule installation.",
            "Our certified technicians handle all installations professionally. We'll conduct a site survey, install your equipment, and ensure optimal performance. Schedule via phone support."
        ]
    ];
    
    // Find matching response
    foreach ($responses as $pattern => $responseArray) {
        $keywords = explode('|', $pattern);
        foreach ($keywords as $keyword) {
            if (strpos($lowerMessage, $keyword) !== false) {
                return $responseArray[array_rand($responseArray)];
            }
        }
    }
    
    // Greeting responses
    if (preg_match('/^(hi|hello|hey|good morning|good afternoon|good evening)/i', $message)) {
        $greetings = [
            "Hello! Welcome to TonyComm support. I'm here to help you with any questions about your internet service. What can I assist you with today?",
            "Hi there! I'm your TonyComm AI assistant. Whether you need help with data usage, billing, or technical issues, I'm here to help. How can I assist you?",
            "Good to see you! I can help you with TonyComm services including data monitoring, payments, technical support, and account management. What do you need help with?"
        ];
        return $greetings[array_rand($greetings)];
    }
    
    // Thank you responses
    if (preg_match('/thank|thanks|appreciate/i', $message)) {
        return "You're very welcome! If you need any more help with your TonyComm services, just ask. Have a great day! 😊";
    }
    
    // Default intelligent response
    $defaultResponses = [
        "I understand you need assistance. While I can help with common questions about data usage, billing, and technical issues, for specific account matters, please contact our support team at +254110345166 or email support@tonycommgroupltd.com.",
        "I'd be happy to help! For the best assistance with your specific situation, I recommend contacting our expert support team:\n📞 +254110345166\n📧 support@tonycommgroupltd.com\n\nThey can access your account and provide personalized help.",
        "Thank you for reaching out! For detailed assistance with your TonyComm services, our human support team is available 24/7. Contact them at +254110345166 for immediate help."
    ];
    
    return $defaultResponses[array_rand($defaultResponses)];
}

// Get AI response
try {
    // Try Gemini API first if enabled and key is valid
    if ($GEMINI_ENABLED && !empty($GEMINI_API_KEY) && $GEMINI_API_KEY !== 'YOUR_GEMINI_API_KEY_HERE') {
        $response = getGeminiResponse($message, $GEMINI_API_KEY, $GEMINI_API_URL);
        $aiProvider = 'gemini';
    } else {
        // Use fallback responses
        $response = getFallbackResponse($message);
        $aiProvider = 'fallback';
        $debugInfo = "Gemini disabled or invalid key. Enabled: " . ($GEMINI_ENABLED ? 'true' : 'false') . ", Key length: " . strlen($GEMINI_API_KEY);
    }
} catch (Exception $e) {
    // If Gemini fails, use fallback
    $response = getFallbackResponse($message);
    $aiProvider = 'fallback_error';
    $debugInfo = "Gemini API error: " . $e->getMessage();
    error_log("Gemini API error: " . $e->getMessage());
}

// Return response
$responseData = [
    'success' => true,
    'response' => $response,
    'provider' => $aiProvider,
    'timestamp' => date('c')
];

// Add debug info in development
if (isset($debugInfo)) {
    $responseData['debug'] = $debugInfo;
}

echo json_encode($responseData);
?>