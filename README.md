# Talksy Pulse

A premium, WhatsApp-like real-time messaging package for Laravel with WebSocket support, built with Tailwind CSS.

## Features

- 💬 **1:1 & Group Chat** — Private and group conversations with admin controls
- ⚡ **Real-time Messaging** — WebSocket-powered via Laravel Reverb
- ✓✓ **Message Status** — Sent, delivered, and read receipts (blue ticks)
- ✍️ **Typing Indicators** — "User is typing..." with animated dots
- 🟢 **Online Status** — Green dot for online, last seen for offline
- 📎 **Media Sharing** — Images, videos, audio, documents with previews
- 😀 **Emoji & Reactions** — Full emoji picker + reactions on messages
- ↩️ **Reply & Forward** — Quote-reply and forward messages
- 🗑️ **Delete Messages** — Delete for me / delete for everyone
- 🔍 **Search** — Search conversations, messages, and contacts
- 🌙 **Dark/Light Mode** — Toggle between themes
- 📱 **Fully Responsive** — Works on mobile, tablet, and desktop

## Installation

### 1. Require the package
```bash
composer require talksy-pulse/laravel-messenger
```

### 2. Publish assets and config
```bash
php artisan vendor:publish --tag=messenger-config
php artisan vendor:publish --tag=messenger-assets
php artisan migrate
```

### 3. Add the trait to your User model
```php
use TalksyPulse\Chat\Traits\Messageable;

class User extends Authenticatable
{
    use Messageable;
}
```

### 4. Set up broadcasting
```bash
php artisan install:broadcasting
composer require laravel/reverb
php artisan reverb:install
```

### 5. Start the servers
```bash
php artisan serve
php artisan reverb:start
```

### 6. Visit the messenger
```
http://localhost:8000/messenger
```

## Configuration

Publish the config file to customize settings:

```php
// config/messenger.php
return [
    'user_model' => \App\Models\User::class,
    'route_prefix' => 'messenger',
    'middleware' => ['web', 'auth'],
    'table_prefix' => 'messenger_',
    'uploads' => [
        'disk' => 'public',
        'max_file_size' => 10240, // KB
    ],
    'messages_per_page' => 50,
];
```

## Namespace

```
TalksyPulse\Chat\
```

## License

MIT
