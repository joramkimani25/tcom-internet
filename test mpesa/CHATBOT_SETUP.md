# TonyComm AI Chatbot Setup Guide

## 🚀 Google Gemini AI Integration

### Step 1: Get Your Gemini API Key

1. **Visit Google AI Studio**: https://aistudio.google.com/app/apikey
2. **Sign in** with your Google account
3. **Click "Create API Key"**
4. **Copy the generated API key**

### Step 2: Configure Your Chatbot

1. **Open** `config/ai.php` in your project
2. **Replace** `YOUR_GEMINI_API_KEY_HERE` with your actual API key
3. **Set** `'enabled' => true` for Gemini
4. **Save the file**

Example configuration:
```php
'gemini' => [
    'api_key' => 'AIzaSyD..._your_actual_key_here',
    'model' => 'gemini-pro',
    'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
    'enabled' => true  // Changed to true
],
```

### Step 3: Test Your Chatbot

1. **Visit** your support page: `http://localhost:8080/support.php`
2. **Click** the chatbot button (bottom right)
3. **Send a message** like "How do I check my data usage?"
4. **Verify** the AI responds intelligently

## 🔧 Alternative: OpenAI ChatGPT Integration

If you prefer ChatGPT instead of Gemini:

1. **Get OpenAI API Key**: https://platform.openai.com/api-keys
2. **Update** `config/ai.php`:
   ```php
   'openai' => [
       'api_key' => 'sk-..._your_openai_key',
       'enabled' => true
   ],
   'gemini' => [
       'enabled' => false  // Disable Gemini
   ]
   ```

## 📋 Features of Your AI Chatbot

### ✅ What it can help with:
- **Data usage** monitoring and dashboard navigation
- **Bill payments** via M-Pesa, bank transfers
- **Technical support** for internet issues
- **Account management** and password changes
- **Service plans** and upgrades
- **Contact information** for human support

### 🎯 Smart Features:
- **Context-aware** responses about TonyComm services
- **Professional tone** matching your brand
- **Fallback system** if AI API is unavailable
- **Typing indicators** for better UX
- **Mobile responsive** design

## 🔒 Security Notes

- **Never commit** API keys to version control
- **Keep** `config/ai.php` secure and private
- **Monitor** API usage in Google AI Studio
- **Set up** usage limits if needed

## 💡 Customization Options

### Adjust AI Behavior:
In `config/ai.php`, modify:
- `temperature`: 0.1 (conservative) to 1.0 (creative)
- `max_tokens`: Response length limit
- `timeout`: API request timeout

### Add More Knowledge:
Edit the system prompt in `api/chatbot.php` to include:
- Specific service plans
- Pricing information
- Company policies
- Additional contact methods

## 🚨 Troubleshooting

### Common Issues:

1. **"Invalid API response"**
   - Check your API key is correct
   - Verify internet connection
   - Check API quotas in Google AI Studio

2. **Chatbot uses fallback responses**
   - Ensure `enabled => true` in config
   - Check API key format
   - Look at browser console for errors

3. **No response from chatbot**
   - Check `api/chatbot.php` file exists
   - Verify PHP curl extension is enabled
   - Check server error logs

## 📊 Monitoring Usage

- **Google AI Studio**: Monitor API calls and usage
- **Server logs**: Check for errors in PHP error log
- **Analytics**: Track chatbot interactions (future enhancement)

## 🎉 You're All Set!

Your TonyComm AI chatbot is now ready to:
- Provide 24/7 customer support
- Answer common questions intelligently
- Direct complex issues to human agents
- Improve customer satisfaction

**Need help?** Contact your development team or check the logs for any issues.