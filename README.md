# Docx to HTML Tool

Ek PHP CLI tool jo `.docx` files ko semantic static HTML pages mein convert
karta hai (`h1`/`h2`/`h3`/`p`/`ul`/`li`).

Do tareeqon se kaam karta hai:

1. **AI mode (recommended, jab OpenAI API key ho):** har docx ka content
   AI ko bheja jaata hai jo khud padh kar samajhta hai ke kya heading hai,
   kya list hai, kya paragraph hai — chahe docx kaisi bhi (kisi bhi banda
   ne, kisi bhi tarike se) likhi ho. Bilkul ChatGPT mein copy-paste karke
   "isko h1 h2 h3 p ul li mein convert kar do" bolne jaisa result, bas
   automatic.
2. **Heuristic mode (free, offline fallback):** agar AI configure nahi hai,
   ya kisi wajah se AI call fail ho jaye (internet na ho, key ghalat ho,
   API down ho), tool khud-ba-khud purane rule-based engine pe fall back
   ho jaata hai (Word styles + word-count/bold/case jaisi heuristics) —
   script **kabhi crash nahi hota, output hamesha milta hai**.

## AI Mode Setup (Recommended)

Ye mode tabhi active hota hai jab OpenAI API key mile — nahi to tool khud
heuristic mode mein chal jaata hai, koi extra step nahi karna padta.

1. [platform.openai.com](https://platform.openai.com/api-keys) se ek API
   key banayein (account banana padega, thoda sa balance add karna hoga —
   `gpt-4o-mini` model use hota hai jo bohot sasta hai, roughly ek city
   guide jaisi 1-2 page ki docx convert karne mein ek cent se bhi kam).
2. Is project folder (`docx-to-html-tool`) ke root mein ek naya file
   banayein naam **`.env`** (bina kisi extension ke, sirf `.env`), andar
   ye ek line likhein:

   ```
   OPENAI_API_KEY=sk-yahan-apni-asal-key-paste-karein
   ```

   Save kar dein. Bas itna hi — dobara `php generate.php` chalayenge to
   console mein `[INFO] AI conversion enabled...` dikhega.
3. **Ye `.env` file kisi ke saath share na karein** — jis kisi ke paas ye
   key hai wo aapke OpenAI account se paise kharch kar sakta hai. Agar tool
   client ko de rahe hain aur wo apni khud ki key use karna chahta hai, to
   bas unhe apna `.env` file banane ko bol dein (upar wale step follow
   karke) — code mein kahin bhi kisi ki key hardcode nahi hai.

Agar `.env` file nahi banate, tool bilkul normal chalega, bas AI use nahi
hoga — console mein ek warning dikhegi aur heuristic mode se kaam chalega.

`src/Config.php` mein `ENABLE_AI_CONVERSION = false` karke AI ko permanently
band bhi kar sakte hain (chahe `.env` mein key ho phir bhi).

## Folder Structure

```
docx-to-html-tool/
├── daily-docs/          <- YAHAN apni .docx files daalein
├── output-html/         <- Yahan generated .html files aayengi
├── templates/
│   └── page.html              (page skeleton — DIRECTLY edit karein)
├── src/                 <- Tool ka poora code (modular classes)
│   ├── Config.php            (sab tunable settings/thresholds — pehle yahan dekhein)
│   ├── Utils.php             (text helpers: escape, slugify, bullet detection, ...)
│   ├── Logger.php            (console output)
│   ├── MetaExtractor.php     (Meta Title: / Meta Description: nikalna)
│   ├── ParagraphExtractor.php(docx ko plain array mein convert karna)
│   ├── HeuristicClassifier.php(heading/list/paragraph guess karna jab style na ho)
│   ├── CityDetector.php      (city ka naam dhoondna: meta -> heading -> paragraph)
│   ├── SlugGenerator.php     (unique filename slug banana, duplicates handle karna)
│   ├── HtmlRenderer.php      (final HTML markup banana — heuristic mode ke liye)
│   ├── AiConverter.php       (OpenAI ko content bhej kar HTML banwana — AI mode)
│   └── DocumentProcessor.php (sab classes ko ek file ke liye chalana)
├── generate.php          <- CLI entry point, ye chalayein
├── composer.json
├── .env                  <- (khud banayein) OPENAI_API_KEY yahan — AI mode ke liye
└── README.md
```

## Setup (ek dafa karna hai)

1. PHP 7.4 ya usse upar install ho (PHP 8.x recommended), saath extensions:
   `zip`, `xml`, `mbstring` (PHP ke normal installation mein ye usually
   already enabled hote hain).
2. [Composer](https://getcomposer.org/) install karein agar pehle se nahi hai.
3. Is folder ke andar terminal khol kar dependencies install karein:

   ```
   composer install
   ```

   Ye `phpoffice/phpword` library download karega (docx parse karne ke
   liye) aur `vendor/` folder + autoloader bana dega.

## Daily Usage

1. Apni 20 (ya jitni bhi) `.docx` files ko **`daily-docs/`** folder mein
   copy/daal dein.
2. Terminal mein is folder ke andar ye command chalayein:

   ```
   php generate.php
   ```

3. Script har file ko process karega aur console mein progress dikhayega,
   jaise:

   ```
   === Processing: karachi-city.docx ===
   [INFO] Detected city: Karachi -> Slug: karachi.html
   [INFO] Saved -> karachi.html | headings=4, paragraphs=9, list items=6 | mode=heuristic
   ```

4. Ready `.html` files **`output-html/`** folder mein mil jaayengi —
   filename city ke naam se banta hai (jaise `karachi.html`), docx ke
   original filename se nahi (details neeche point 5 mein).
5. Agla din nayi files daily-docs/ mein daal kar dobara `php generate.php`
   chala dein — pehle se maujood output files overwrite ho jaayengi agar
   unka slug same nikla; naye/duplicate city naam ke liye khud-ba-khud
   `-2`, `-3` suffix lag jaata hai taake koi file overwrite na ho.

## Ye Tool Kya Karta Hai (Summary)

- **AI configured hai to:** poora docx content (bold ke saath) AI ko diya
  jaata hai, wo khud decide karta hai ke `h1`/`h2`/`h3`/`p`/`ul>li` kahan
  lagenge — chahe docx mein koi consistent formatting/style ho ya na ho.
  Kabhi `<ol>` nahi banta (AI ko explicitly mana kiya gaya hai).
- **AI na ho / fail ho jaye to (heuristic mode):**
  - **Proper Word styles hain to:** Heading 1/2/3 -> `<h1>/<h2>/<h3>`,
    Normal paragraph -> `<p>`, bold run -> `<strong>`, italic run -> `<em>`,
    bullet/numbered list -> `<ul><li>` (kabhi `<ol>` nahi banta).
  - **Styles nahi hain (plain text) to:** heuristic rules lagti hain —
    chhoti line, bina ending punctuation ke (`?` allowed hai), bold/ALL
    CAPS/Title Case ho to heading; pehli heading `h1`, baaki sab `h3`;
    `Q.`/`Q:` se shuru hone wali line hamesha heading; `-`, `*`, `•`, ya
    `1.`/`1)`/`i.` se shuru hone wali lines, aur bina kisi marker ke bhi
    ":"-ending line ke baad "Name – description" jaisi consecutive lines,
    `<ul><li>` ban jaati hain; baaki sab `<p>` mein.
- **Meta Title: / Meta Description:** lines body content se hata kar
  `<title>` aur `<meta name="description">` mein daal di jaati hain. Agar
  docx mein ye lines mil hi na hon, tool khud ek hardcoded fallback bana
  leta hai using detected city — jaise **"Call Center Service in Karachi"**
  (service ka naam aur ye fallback text `src/Config.php` ke `SERVICE_NAME`
  / `DEFAULT_TITLE_TEMPLATE` / `DEFAULT_DESCRIPTION_TEMPLATE` constants se
  tune hota hai). City bhi detect na ho paye to title pehli heading se, ya
  aakhri resort docx ke filename se ban jaata hai.
- **City detection:** pehle Meta Title se ("... in Karachi" -> "Karachi"),
  phir pehli heading se, phir pehle paragraph se — jo bhi pehle mil jaye,
  usi se filename slug banta hai (`karachi.html`). Kuch na mile to docx ke
  apne filename se slug banta hai. Duplicate slug par `-2`, `-3` lagta hai.
- **Crash-safe:** koi bhi ek file corrupt/unreadable ho ya usmein koi
  unexpected cheez ho, to sirf wahi file skip hoti hai (error console mein
  print hota hai) aur script agli files process karta rehta hai.

## Page Template

**Asal template file jo har baar use hoti hai: `templates/page.html`**

Ye ek plain, bare-bones `.html` file hai — koi header/footer/nav/CSS nahi,
koi PHP code nahi. Bas 3 placeholders hain jo tool khud fill karta hai,
baaki jo bhi likhein wahi output mein jayega:

| Placeholder | Kya bharta hai |
|---|---|
| `{{TITLE}}` | Page ka `<title>` (Meta Title: se, ya fallback — upar dekhein) |
| `{{DESCRIPTION}}` | `<meta name="description">` (Meta Description: se, ya fallback) |
| `{{CONTENT}}` | docx se convert hua asal HTML content (headings/paragraphs/lists) |

**Apni profile top per add karni ho:** `templates/page.html` kholein, andar
`<main>` ke andar ek comment diya hua hai jahan `{{CONTENT}}` se UPAR aap
apna HTML likh sakte hain. Wo block **har generated page** pe fixed rahega,
sirf `{{CONTENT}}` (docx ka content) har file mein badalta hai.

Agar `templates/page.html` file delete/missing ho jaye, tool crash nahi
hoga — saaf error console mein print hoga aur har file skip ho jayegi jab
tak file wapas na aaye.

## Heuristic Rules Tweak Karna

Agar heading/list detection ka behavior change karna ho (jaise heading ke
liye max word count, bullet characters, ya city-naam ke stopwords), to
sirf **`src/Config.php`** file kholein — wahan sab thresholds ek hi jagah
comments ke saath diye hain. Baaki code ko chhedne ki zaroorat nahi.

## Known Limitations

- Tables aur images docx ke andar ignore hoti hain (tool sirf text/
  headings/lists/paragraphs handle karta hai).
- Native Word lists (proper bullet/number style wali) mein ordered vs
  unordered ka pakka pata lagana docx ke internal numbering.xml se easy
  nahi hai — is tool mein wo best-effort guess hai (default `<ul>`).
  Iske liye code `src/ParagraphExtractor.php` mein `guessListType()`
  method mein hai, agar zaroorat pade to wahan improve kiya ja sakta hai.
