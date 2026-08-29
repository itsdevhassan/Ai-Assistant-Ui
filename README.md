# AI Assistant

A complete, self-hosted AI chatbot web application: PHP 8 + MySQL + Bootstrap 5,
with real AI chat (streaming), math solving, code generation, image generation,
image/file understanding, Google OAuth, persistent conversation history, an
admin panel, and dark/light mode.

This README walks a beginner through getting it running locally in XAMPP and
configuring the API keys it needs.

---

## 1. Requirements

- **XAMPP** (or any Apache + PHP + MySQL stack) with **PHP 8.1+**
- PHP extensions: `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `json` (all enabled by default in XAMPP)
- A MySQL/MariaDB server (bundled with XAMPP)
- An API key for an AI provider (any OpenAI-compatible Chat Completions API)
- *(Optional)* An API key for an image-generation provider (OpenAI-compatible Images API)
- *(Optional)* Google OAuth credentials, for "Continue with Google"

---

## 2. Folder placement

Copy (or extract) the whole `AI-Assistant` folder into your XAMPP `htdocs` directory:

```
C:\xampp\htdocs\AI-Assistant        (Windows)
/Applications/XAMPP/htdocs/AI-Assistant   (macOS)
/opt/lampp/htdocs/AI-Assistant      (Linux)
```

You should end up with `htdocs/AI-Assistant/index.php` etc.

---

## 3. Create the database

1. Start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
3. Create a new database called `ai_assistant` (or let the import do it — the
   SQL file creates it automatically).
4. Go to the **Import** tab, choose `database.sql` from this project's folder, and click **Go**.

This creates all tables (`users`, `conversations`, `messages`, `uploads`,
`password_resets`, `rate_limits`) plus one default admin account:

```
Email:    admin@example.com
Password: ChangeMe123!
```

**Log in and change this password immediately** (via Settings → Password),
or delete that row and promote your own account to admin from the admin panel.

---

## 4. Configure environment variables

1. In the project folder, copy `.env.example` to a new file named `.env`.
2. Open `.env` and fill in the values below.

### 4.1 Database

```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=ai_assistant
DB_USER=root
DB_PASS=
```

These are the default XAMPP MySQL credentials (root user, no password). Adjust if yours differ.

### 4.2 App URL

```
APP_URL=http://localhost/AI-Assistant
```

Change this if you placed the project in a different subfolder or use a different hostname.

### 4.3 AI Chat API (required for real responses)

The app speaks to **any OpenAI-compatible Chat Completions endpoint** —
OpenAI itself, Azure OpenAI, OpenRouter, Groq, a local model server, etc.

```
AI_API_URL=https://api.openai.com/v1/chat/completions
AI_API_KEY=your-ai-api-key-here
AI_MODEL=gpt-4o-mini
```

Get an OpenAI key at `https://platform.openai.com/api-keys`, or point
`AI_API_URL` / `AI_MODEL` at whichever compatible provider you use.

If you leave `AI_API_KEY` empty, the app still runs, but the chat will reply
with a message telling you the AI isn't configured yet — it will **not**
fake a response.

### 4.4 Image generation (optional)

```
IMAGE_API_URL=https://api.openai.com/v1/images/generations
IMAGE_API_KEY=your-image-api-key-here
IMAGE_MODEL=dall-e-3
```

Uses the same style of key as above. Leave blank to disable — the Image
button will show a clear "not configured" error instead of failing silently.

### 4.5 Google OAuth (optional, for "Continue with Google")

1. Go to `https://console.cloud.google.com/apis/credentials`.
2. Create an **OAuth 2.0 Client ID** of type **Web application**.
3. Under **Authorized redirect URIs**, add exactly:
   ```
   http://localhost/AI-Assistant/auth/google-callback.php
   ```
4. Copy the generated **Client ID** and **Client Secret** into `.env`:
   ```
   GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=your-client-secret
   GOOGLE_REDIRECT_URI=http://localhost/AI-Assistant/auth/google-callback.php
   ```

If these are left blank, the "Continue with Google" buttons are automatically
hidden — the app never shows a fake Google login.

### 4.6 App key

```
APP_KEY=change-this-to-a-random-32-char-string
```

Set this to any long random string (used as a general secret; you can
generate one at a password generator site or by running
`php -r "echo bin2hex(random_bytes(16));"` in a terminal).

---

## 5. Run it

With Apache + MySQL running in XAMPP, visit:

```
http://localhost/AI-Assistant/
```

You should see the landing page. Click **Get Started** to register an
account, or **Login** with the admin credentials from step 3.

---

## 6. Project structure

```
AI-Assistant/
├── api/                   # JSON/streaming API endpoints
│   ├── auth.php           # register, login, logout, profile, password
│   ├── chat.php           # streaming chat + regenerate
│   ├── conversations.php  # list, create, rename, delete, search
│   ├── image.php          # AI image generation
│   ├── messages.php       # message list, like/dislike, delete
│   └── upload.php         # secure file/image uploads
├── assets/
│   ├── css/style.css
│   ├── js/ (app.js, auth.js, theme.js, settings.js)
│   └── images/
├── config/
│   ├── config.php         # loads .env, defines constants, error handling
│   └── database.php       # PDO connection
├── includes/
│   ├── auth.php           # Auth class (register/login/Google OAuth)
│   ├── ai.php              # AIService class (chat/streaming/images)
│   ├── functions.php      # shared helpers (current_user, require_login, ...)
│   └── security.php       # CSRF, sanitization, rate limiting, upload validation
├── admin/                 # separate admin authentication + dashboard
│   ├── login.php
│   ├── index.php
│   ├── users.php
│   └── analytics.php
├── auth/                  # login/register/logout/Google/password reset pages
├── uploads/                # user-uploaded files (never executable, see .htaccess)
├── index.php               # landing page
├── chat.php                 # main chat application
├── settings.php             # account/appearance/chat/privacy settings
├── database.sql             # full schema + default admin
├── .env.example
└── .htaccess
```

---

## 7. How the pieces fit together

```
Browser (fetch/AJAX, SSE streaming)
    │
    ▼
/api/*.php  →  requires login + CSRF token + rate limit check
    │
    ▼
includes/ai.php  →  calls AI_API_URL / IMAGE_API_URL with your server-side key
    │
    ▼
MySQL (via PDO prepared statements)  →  conversations & messages persisted
```

The AI API key is only ever read in PHP (`includes/ai.php`) and is never
sent to the browser or included in any JavaScript file.

### Streaming

`/api/chat.php` streams the AI's response back to the browser using
Server-Sent Events as soon as each token/chunk arrives from the provider,
so the reply appears progressively instead of all at once. The **Stop**
button aborts the `fetch()` on the client, which also drops the upstream
connection to the AI provider.

### Conversation memory & context management

Every message is stored in MySQL. When you send a new message, the backend
loads the conversation's history and sends the AI only the most recent ~20
messages verbatim. If a conversation grows beyond ~30 messages, the older
messages are first condensed into a short summary (via one extra AI call)
so the model still has context without an ever-growing, costly prompt.

---

## 7.1 File analysis — what's real vs. documented limitation

- **Images**: if `AI_VISION_ENABLED=true` and your `AI_MODEL` supports vision,
  uploaded images are sent to the AI as real image input (base64 URL), so
  "explain this screenshot" etc. genuinely works.
- **.txt / .csv**: the file's actual text content is read server-side
  (`AIService::extractTextFromFile()`) and given to the AI as context, so
  questions about these files are answered from their real contents.
- **.pdf / .docx**: these are accepted by the upload validator and stored
  safely, but their text is **not** extracted in this build — parsing PDFs
  and Word documents properly needs an extra library (e.g.
  `smalot/pdfparser` or `phpoffice/phpword` via Composer) that isn't bundled
  here to keep the project dependency-free. When a `.pdf`/`.docx` is
  attached, the AI is told the filename and explicitly informed it can't
  read the contents yet, and it will ask you to paste the relevant text
  instead of pretending to have read the file. If you want full PDF/DOCX
  analysis, install one of those libraries via Composer and extend
  `AIService::extractTextFromFile()` — the integration point is already there.

---

## 8. Security features implemented

- Passwords hashed with `password_hash()` / verified with `password_verify()`
- CSRF tokens required on every state-changing request (forms + API)
- PDO **prepared statements** everywhere — no raw string-built SQL
- Session cookies set `HttpOnly`, `SameSite=Lax`
- Server-side rate limiting (chat, image generation, uploads, login, admin login)
- Upload validation: extension **and** real MIME type checked via `finfo`,
  random filenames, uploads served from a directory with script execution
  disabled (`uploads/.htaccess`)
- AI responses rendered as Markdown, sanitized client-side with DOMPurify
  before insertion into the page (prevents stored/reflected XSS)
- Generic error messages shown to users; real errors/stack traces are
  logged server-side only (`storage_error.log`), never displayed
- `.env`, `.sql`, and `.log` files blocked from direct web access via `.htaccess`
- Separate admin authentication check (`is_admin` flag) gating `/admin/*`

---

## 9. Production deployment notes

- Set `APP_DEBUG=false` in `.env` on any public server.
- Serve the site over HTTPS and set `session.cookie_secure` in your PHP
  config (or add `ini_set('session.cookie_secure', 1)` in `config/config.php`).
- Use a real MySQL user (not `root`) with only the privileges this app needs.
- Set up a real SMTP mailer for password-reset emails (the app currently
  uses PHP's built-in `mail()`, which many hosts disable — swap in
  PHPMailer/SMTP for reliable delivery in production).
- Make sure `uploads/` is writable by the web server user but still has
  the bundled `.htaccess` in place to block script execution.
- Rotate `APP_KEY`, database credentials, and API keys periodically, and
  never commit `.env` to version control (it's already in `.gitignore`).

---

## 10. Testing checklist

Use this to confirm everything works after setup:

1. Register a new account
2. Log in / log out
3. Configure Google OAuth and log in with Google
4. Start a new chat and send a message (confirms `AI_API_KEY` works)
5. Ask a math question, e.g. "Solve 2x + 5 = 15"
6. Ask a coding question and confirm syntax highlighting + Copy Code button
7. Regenerate a response
8. Stop a response mid-generation
9. Rename and delete a conversation
10. Search conversations from the sidebar
11. Generate an image (confirms `IMAGE_API_KEY` works)
12. Upload an image and ask a question about it (if `AI_VISION_ENABLED=true`)
13. Toggle dark/light mode and confirm it persists after reload
14. Resize the browser to mobile width and use the off-canvas sidebar
15. Open Settings and update your name, password, and theme
16. Log in to `/admin/login.php` with the admin account
17. View the admin dashboard, users list, and analytics
18. Disable and re-enable a test user from the admin panel
19. Trigger a rate limit (send many messages quickly) and confirm a friendly error
20. Delete your account from Settings → Privacy

---

## 11. Troubleshooting

- **"Database connection failed."** — Check `DB_HOST`/`DB_USER`/`DB_PASS` in
  `.env` and that MySQL is running in the XAMPP control panel.
- **Chat replies with "AI API is not configured yet."** — Set `AI_API_URL`
  and `AI_API_KEY` in `.env`.
- **Google button doesn't appear** — `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET`
  are empty; the app hides the button rather than showing a broken login.
- **"redirect_uri_mismatch" from Google** — The redirect URI in Google Cloud
  Console must exactly match `GOOGLE_REDIRECT_URI` in `.env`, including
  `http://` vs `https://` and the exact path.
- **Streaming doesn't show progressively** — Some proxies buffer output;
  the app already disables buffering (`X-Accel-Buffering: no`,
  `ob_implicit_flush`), but certain shared hosts may still buffer PHP output.

---

Enjoy your self-hosted AI assistant.
