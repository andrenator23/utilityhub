# ConvertKit — PHP File Converter

A lightweight, self-hosted web tool for converting files between formats — all in pure PHP with SQLite. **Privacy-first: files never leave your server.**

## ✨ Features

- **📄 PDF → Text** — Extract plain text from PDF files (uses `pdftotext`)
- **🖼 PDF → Image** — Convert PDF pages to JPEG or PNG (uses Imagick or Ghostscript)
- **📝 PDF ↔ DOC/DOCX** — Convert between PDF and Word documents (uses LibreOffice)
- **🎨 Image Format Conversion** — Convert between JPEG, PNG, GIF, and WebP (uses GD)
- **📐 Image Resizing** — Resize images with aspect ratio preservation (uses GD)
- **📑 PDF Merge** — Combine multiple PDFs into one document (uses Ghostscript or pure PHP)
- **✂️ PDF Split** — Split a PDF into individual page files (uses Ghostscript or pure PHP)
- **🖼 Image → PDF** — Convert images to a single PDF document (uses GD)
- **🗜 Compress PDF** — Reduce PDF file size with configurable quality (uses Ghostscript)
- **🗜 Compress Image** — Reduce image file size by adjusting quality and dimensions (uses GD)
- **📱 QR Code Generator** — Generate QR codes from text/URLs (pure PHP, no API calls)
- **🔐 File Hash Generator** — Compute MD5, SHA-1, SHA-256, SHA-512 checksums (pure PHP)
- **📊 CSV ↔ JSON** — Convert between CSV and JSON formats (pure PHP)
- **📝 Markdown → HTML** — Convert Markdown to rendered HTML (self-contained parser)
- **📝 Document Editor** — WYSIWYG editor with formatting toolbar. Save as HTML, TXT, PDF, DOC, DOCX
- **📊 Excel Editor** — Upload .xlsx/.csv/.xls, edit in an interactive table. Save as .xlsx/.csv/.json
- **❤️ Donate/Support** — Built-in donation page with PayPal, BTC (with auto QR), GCash, Maya
- **🔒 Privacy-first** — Files never leave your server. IPs are hashed for privacy.
- **📊 Conversion Logging** — All conversions tracked in SQLite database
- **⚡ No external APIs** — Everything runs locally with server-side tools

## 📋 Requirements

### PHP
- PHP 8.0 or higher
- SQLite3 extension
- GD extension (for image operations)
- Optional: Imagick extension (for better PDF → Image)

### System Tools (optional — features degrade gracefully)
- `poppler-utils` (pdftotext) — for PDF → Text conversion
- `libreoffice` — for PDF ↔ DOC/DOCX conversion
- `ghostscript` (gs) — for PDF → Image, PDF Merge, PDF Split, and PDF Compression
- No tools needed for: QR Code, File Hash, CSV ↔ JSON, Markdown → HTML, Image conversion/resize/compress (pure PHP with GD)

### Installation

```bash
# Install PHP and extensions
sudo apt-get update
sudo apt-get install -y php php-sqlite3 php-gd php-imagick

# Install optional system tools
sudo apt-get install -y poppler-utils libreoffice ghostscript
```

## 🚀 Quick Start

```bash
# Clone the repository
git clone https://github.com/your-org/convertkit.git
cd convertkit

# Start the PHP development server
php -S 0.0.0.0:8080 -t .

# Open in your browser
# http://localhost:8080

# (Optional) Run the environment checker
# http://localhost:8080/installer.php
```

## 🚀 Quick Start (Alternative — Environment Check)

Run the built-in installer to verify your server setup before using ConvertKit:

```bash
php -S 0.0.0.0:8080 -t .
# Open http://localhost:8080/installer.php
```

The installer checks:
- ✅ PHP version (8.0+ required)
- ✅ Required PHP extensions (sqlite3, gd, mbstring, zip, simplexml)
- ✅ Optional PHP extensions (imagick, curl)
- ✅ System tools (pdftotext, LibreOffice, Ghostscript, wkhtmltopdf)
- ✅ PHP configuration (upload limits, execution time, memory)
- ✅ Directory permissions (uploads/, output/, config/)
- ✅ .htaccess protection for sensitive directories
- ✅ SQLite database initialization

**After setup, delete `installer.php` for security.**

## 📁 Project Structure

```
convertkit/
├── index.php              # Main entry point (router + UI)
├── installer.php          # Server environment checker (delete after setup)
├── lib/
│   ├── Converter.php      # Base abstract class with shared utilities
│   ├── PdfToText.php      # PDF → Text converter
│   ├── PdfToImage.php     # PDF → Image converter
│   ├── PdfToDoc.php       # PDF → DOC/DOCX converter
│   ├── DocToPdf.php       # DOC/DOCX → PDF converter
│   ├── ImageConverter.php # Image format converter
│   ├── ImageResizer.php   # Image resizer
│   ├── PdfMerge.php       # PDF merge (combine multiple PDFs)
│   ├── PdfSplit.php       # PDF split (extract pages)
│   ├── ImageToPdf.php     # Image → PDF converter
│   ├── PdfCompress.php    # PDF compression
│   ├── ImageCompress.php  # Image compression
│   ├── QrCodeGenerator.php # QR code generator
│   ├── FileHash.php       # File hash generator (MD5/SHA)
│   ├── CsvJson.php        # CSV ↔ JSON converter
│   ├── MarkdownHtml.php   # Markdown → HTML converter
│   ├── DocumentEditor.php # WYSIWYG document editor
│   └── ExcelEditor.php    # Spreadsheet editor
├── static/
│   └── style.css          # Application styles
├── config/
│   ├── donate.php         # Donate page configuration
│   └── .gitkeep
├── uploads/
│   ├── .gitkeep           # Upload directory placeholder
│   └── .htaccess          # Deny direct access
├── output/
│   ├── .gitkeep           # Output directory placeholder
│   └── .htaccess          # Deny direct access
├── schema.sql             # Database schema
├── convertkit.db          # SQLite database (auto-created)
├── README.md
└── .gitignore
```

## 🖥 Usage

1. Start the server: `php -S 0.0.0.0:8080 -t .`
2. Open `http://localhost:8080` in your browser
3. Choose a conversion type from the tabs
4. Upload a file and click "Convert"
5. Download the converted file

### Conversion Types

| Tab | Input | Output | Required Tool |
|-----|-------|--------|---------------|
| PDF → Text | PDF | TXT | pdftotext (poppler-utils) |
| PDF → Image | PDF | JPEG / PNG | Imagick or Ghostscript |
| PDF → DOC | PDF | DOC / DOCX | LibreOffice |
| DOC → PDF | DOC / DOCX | PDF | LibreOffice |
| Convert Image | JPEG/PNG/GIF/WebP | JPEG/PNG/GIF/WebP | GD |
| Resize Image | JPEG/PNG/GIF/WebP | JPEG/PNG/GIF/WebP | GD |
| PDF Merge | Multiple PDFs | PDF | Ghostscript (or pure PHP fallback) |
| PDF Split | PDF | Multiple PDFs (per page) | Ghostscript (or pure PHP fallback) |
| Image → PDF | JPEG/PNG/GIF/WebP | PDF | GD |
| Compress PDF | PDF | PDF | Ghostscript |
| Compress Image | JPEG/PNG/GIF/WebP | JPEG/PNG/GIF/WebP | GD |
| QR Code | Text/URL | PNG | GD |
| File Hash | Any file | TXT (hash values) | None (pure PHP) |
| CSV ↔ JSON | CSV / JSON | JSON / CSV | None (pure PHP) |
| Markdown → HTML | Markdown (.md/.txt) | HTML | None (pure PHP) |
| Document Editor | Text (typed) | HTML / TXT / PDF / DOC / DOCX | wkhtmltopdf (optional), LibreOffice (optional), GD |
| Excel Editor | .xlsx / .csv / .xls | .xlsx / .csv / .json | ZipArchive + SimpleXML, LibreOffice (optional) |
| Donate / Support | — | — | Config file (config/donate.php) |

### Notes

- **File size limits** are controlled by PHP's `upload_max_filesize` and `post_max_size` settings.
- **Error handling** is graceful — if a required system tool is missing, you'll see a clear message with installation instructions.
- **Privacy**: IP addresses are SHA-256 hashed before logging. No data is sent to external services.

## ⚙️ Configuration

### PHP Settings

For larger files, adjust these in your `php.ini`:

```ini
upload_max_filesize = 100M
post_max_size = 100M
max_execution_time = 300
memory_limit = 256M
```

### Web Server (Production)

For production use, configure your web server (Apache/Nginx) to serve the `convertkit/` directory and deny access to `*.db` files.

Example Nginx config:

```nginx
server {
    listen 80;
    server_name convertkit.example.com;
    root /var/www/convertkit;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.db$ {
        deny all;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

## 🔒 Privacy

- All file processing happens **entirely on your server**
- No files are uploaded to third-party services
- IP addresses are **SHA-256 hashed** before storage
- Conversion logs include only basic metadata (file sizes, timestamps, conversion type)
- Uploaded files are **temporary** — they exist only for the duration of the conversion

## 📊 Database

ConvertKit uses SQLite for lightweight tracking. The `conversions` table logs:

| Column | Description |
|--------|-------------|
| `id` | Auto-incrementing ID |
| `conversion_type` | e.g., pdf_to_text, image_resize |
| `input_file` | Original filename |
| `output_file` | Generated filename |
| `input_size` | Input file size in bytes |
| `output_size` | Output file size in bytes |
| `status` | success / error |
| `error_message` | Error details (if any) |
| `ip_hash` | SHA-256 of client IP |
| `created_at` | Timestamp |

## 🧪 Development

```bash
# Check PHP syntax
php -l index.php
php -l lib/Converter.php

# Start dev server with error reporting
php -d error_reporting=1 -d display_errors=1 -S 0.0.0.0:8080 -t .
```

## 📝 License

MIT License. Free for personal and commercial use.

## 🤝 Contributing

Contributions welcome! Please open an issue or pull request on GitHub.

---

Built with ❤️ for privacy-conscious users everywhere.
