# BizBot Laravel Package Setup (Laravel + Vue)

This guide shows how to set up and test the package in another Laravel project
that uses Vue on the frontend.

## 1) Install the package

From your Laravel app root:

```bash
composer require bizbot/laravel-bizbot
```

Laravel auto-discovers the service provider.

## 2) Publish config (optional)

```bash
php artisan vendor:publish --tag=bizbot-config
```

This will create `config/bizbot.php` in your Laravel app.

## 3) Configure .env

Add these in your app `.env`:

```env
# BizBot WhatsApp API
BIZBOT_API_URL=https://api.bizbot.one
BIZBOT_API_KEY=your_bizbot_api_key_here
BIZBOT_CHANNEL_GUID=your_channel_guid_here

# Ecare SMS API
BIZBOT_SMS_BASE_URL=https://send.ecaresms.com
BIZBOT_SMS_SEND_PATH=/api/v3/sms/send
BIZBOT_SMS_HTTP_SEND_PATH=/api/http/sms/send
BIZBOT_SMS_API_TOKEN=your_ecare_sms_api_token_here
BIZBOT_SMS_SENDER_ID=YourSenderId
BIZBOT_SMS_TYPE=plain

# HTTP timeouts
BIZBOT_TIMEOUT=15
BIZBOT_SMS_TIMEOUT=30
```

## 4) Create a test controller (Laravel)

Create a controller in your app:

`app/Http/Controllers/BizbotTestController.php`

```php
<?php

namespace App\Http\Controllers;

use Bizbot\BizbotManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BizbotTestController extends Controller
{
    public function send(Request $request, BizbotManager $bizbot): JsonResponse
    {
        $request->validate([
            'phone' => ['required', 'string'],
            'message' => ['required', 'string'],
        ]);

        $result = $bizbot->deliver($request->phone, $request->message);

        return response()->json($result);
    }
}
```

## 5) Add a test API route

Add to your app `routes/api.php`:

```php
use App\Http\Controllers\BizbotTestController;
use Illuminate\Support\Facades\Route;

Route::post('/bizbot/test', [BizbotTestController::class, 'send']);
```

## 6) Create a simple Vue test file

Create a Vue component in your app, example:

`resources/js/components/BizbotTest.vue`

```vue
<template>
  <div class="bizbot-test">
    <h3>BizBot Test</h3>
    <input v-model="phone" placeholder="Phone (e.g. 01711111111)" />
    <input v-model="message" placeholder="Message" />
    <button @click="send">Send</button>
    <pre v-if="result">{{ result }}</pre>
  </div>
</template>

<script>
export default {
  data() {
    return {
      phone: '',
      message: '',
      result: null,
    };
  },
  methods: {
    async send() {
      this.result = null;
      const res = await fetch('/api/bizbot/test', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ phone: this.phone, message: this.message }),
      });
      this.result = await res.json();
    },
  },
};
</script>

<style scoped>
.bizbot-test {
  display: grid;
  gap: 8px;
  max-width: 420px;
}
input, button {
  padding: 8px;
}
</style>
```

Then register it in your Vue entry file (example):

`resources/js/app.js`

```js
import { createApp } from 'vue';
import BizbotTest from './components/BizbotTest.vue';

createApp({ components: { BizbotTest } }).mount('#app');
```

Add `<bizbot-test />` in your Blade view.

## 7) Run and test

```bash
php artisan serve
```

Open your page with the Vue component and send a test message.

---

Notes:
- If you already use Vue 2 or a different setup, adjust the Vue registration.
- If you use CSRF protection on API routes, keep routes in `routes/api.php`
  (it is stateless by default).
