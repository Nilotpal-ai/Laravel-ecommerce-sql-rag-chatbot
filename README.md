# Laravel 12 Full-Stack eCommerce Application

A full-stack eCommerce web application built with **Laravel 12**, **PHP 8.2+**, **MySQL/MariaDB**, **Tailwind CSS**, and **Stripe Checkout**, featuring a **database-aware (SQL RAG) AI Shopping Assistant** powered by the **Google Gemini REST API**.

## Features

- **Authentication & OAuth:** Laravel Fortify (login, registration, password reset) + Laravel Socialite (Google, GitHub, Facebook, LinkedIn) with role-based admin middleware (`isAdmin()`).
- **Storefront & Catalog Filtering:** Responsive product catalog (`/shop`) with parent/child category filtering, `sale_price`-aware price range filters, stock availability filter, `COALESCE(sale_price, price)` sorting, and persistent query-string pagination.
- **Shopping Cart & Checkout:** Session/database-backed cart, Stripe Checkout integration with static return routes (`/stripe/success`, `/stripe/cancel/{orderNumber}`), and Stripe webhook handling (`POST /stripe/webhook`).
- **Customer Order Tracking:** Authenticated order history (`/orders`) and detailed order tracking views (`/orders/{order}`) via `OrderHistoryController`.
- **Queued Transactional Emails:** Asynchronous Markdown confirmation and order status update emails processed via Laravel's database queue worker (`--queue=emails,default`).
- **Admin Dashboard:** Protected `/admin` panel for managing categories, products, multi-image uploads, and orders.
- **AI Shopping & Order Assistant (SQL RAG):**
  - Self-contained floating `<x-chatbot />` Blade widget built with Tailwind CSS and vanilla JavaScript.
  - Pure PHP/Laravel architecture calling the Google Gemini REST API directly via Laravel's `Http` client (`GeminiChatService`).
  - Real-time SQL RAG context builder (`ChatbotContextService`) that retrieves live matching products, prices, stock, and the authenticated customer's recent orders (`orders` & `order_items`)—no external vector database or Python service required.
  - Persistent conversation history stored in `conversations` and `messages` tables with rate-limited endpoints (`throttle:20,1`).

## Tech Stack

- **Backend:** Laravel 12, PHP 8.2+
- **Database:** MySQL / MariaDB (tested locally on MariaDB 10.4.32)
- **Frontend:** Blade, Tailwind CSS, Vite
- **Payments:** Stripe Checkout & Stripe CLI (webhooks)
- **AI:** Google Gemini REST API (via `Http` facade)
- **Local Environment:** Windows + XAMPP (`http://localhost:8000`)

## Prerequisites

- PHP 8.2+ with `curl`, `mbstring`, `openssl`, `pdo_mysql`, and `fileinfo` extensions enabled
- Composer
- Node.js & npm
- MySQL or MariaDB
- [Stripe CLI](https://stripe.com/docs/stripe-cli) (for local webhook testing)
- A [Google AI Studio](https://aistudio.google.com/) API key for the chatbot

## Local Setup Instructions

### 1. Clone the Repository & Install Dependencies

```bash
git clone <your-repo-url>
cd ecommerce
composer install
npm install
```

### 2. Configure Environment Variables

Copy `.env.example` to `.env` and generate the application key:

```bash
cp .env.example .env
php artisan key:generate
```

Update the following sections in your `.env` file:

```env
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ecommerce
DB_USERNAME=root
DB_PASSWORD=

# Queue (for order confirmation & status emails)
QUEUE_CONNECTION=database

# Stripe Checkout
STRIPE_KEY=your_stripe_publishable_key
STRIPE_SECRET=your_stripe_secret_key
STRIPE_WEBHOOK_SECRET=your_stripe_webhook_secret

# Google Gemini AI Chatbot (SQL RAG)
GEMINI_API_KEY=your_gemini_api_key
GEMINI_MODEL=gemini-3-flash-preview
GEMINI_BASE_URL=[https://generativelanguage.googleapis.com/v1beta](https://generativelanguage.googleapis.com/v1beta)
GEMINI_TIMEOUT=20
```

> **Note:** Never commit your `.env` file or API keys to GitHub. Check available models for your key in Google AI Studio if a model name returns a 404.

### 3. Run Migrations & Link Storage

This creates all core eCommerce tables as well as the `conversations` and `messages` tables used by the AI chatbot:

```bash
php artisan migrate
php artisan storage:link
```

Clear configuration and view caches after updating `.env`:

```bash
php artisan config:clear
php artisan view:clear
```

### 4. Build Frontend Assets

```bash
npm run build
```

*(Or run `npm run dev` during active development.)*

### 5. Run the Application Locally

Start each process in its own terminal tab:

```bash
# Terminal 1: Laravel dev server
php artisan serve

# Terminal 2: Queue worker for transactional emails
php artisan queue:work --queue=emails,default

# Terminal 3: Stripe CLI webhook listener (optional, for payment testing)
stripe listen --forward-to http://localhost:8000/stripe/webhook
```

Visit **`http://localhost:8000`** in your browser.

## AI Chatbot Architecture

| File | Responsibility |
| :--- | :--- |
| `app/Services/GeminiChatService.php` | Calls the Gemini REST API (`generateContent`) with timeouts, retries, and role mapping (`assistant` → `model`). |
| `app/Services/ChatbotContextService.php` | Extracts keywords, queries live `products` and authenticated `orders`/`order_items`, and builds store-only system guardrails. |
| `app/Http/Controllers/ChatbotController.php` | Manages `GET /chatbot/history`, `POST /chatbot/message` (`throttle:20,1`), and `POST /chatbot/clear`. |
| `app/Models/Conversation.php` & `Message.php` | Persists chat threads per logged-in user or guest session. |
| `resources/views/components/chatbot.blade.php` | Floating storefront chat widget with history loading, quick-prompt chips, and Markdown link rendering. |

### Windows / XAMPP SSL Note
If you encounter `cURL error 60: SSL certificate problem` when calling the Gemini API on local Windows/XAMPP, configure `curl.cainfo` in `php.ini` with an updated `cacert.pem` bundle (or use `->withoutVerifying()` in `GeminiChatService` strictly for local debugging).

## Pushing to GitHub

```bash
git status
git add .
git commit -m "Add Gemini SQL RAG AI chatbot and update README"
git push
```

## License

This project is open-sourced software licensed under the MIT license.
