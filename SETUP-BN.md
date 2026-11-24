# IQU Registration — Claude Code ডিজাইন সেটআপ গাইড

## ফোল্ডারে যা যাবে

এই জিপের সব ফাইল প্লাগিনের রুটে রাখুন (যেখানে `iqu-registration.php` আছে):

| ফাইল | কাজ |
|---|---|
| `CLAUDE.md` | এই প্লাগিনের জন্য Claude Code-এর নিয়ম (WordPress, বিলিং সতর্কতা, ডিজাইন, QA লুপ) |
| `DESIGN.md` | IQU-র নিজস্ব ডিজাইন সিস্টেম — আপনার CSS থেকে বের করা আসল টোকেন |
| `setup-claude.ps1` / `.sh` | ৪টি টুল এক কমান্ডে ইনস্টল |
| `make-release.ps1` / `.sh` | WordPress-এ আপলোডের জিপ বানায়, Claude-এর ফাইল বাদ দিয়ে |
| `.distignore` | রিলিজ ও git থেকে কী বাদ যাবে |

## ভিডিওর প্যাক থেকে যা বদলানো হয়েছে, এবং কেন

- **DESIGN.md:** Stripe/Linear-এর ডিজাইন বসালে IQU-র ব্র্যান্ড (নেভি #1a5276, গোল্ড #f0b429, Poppins) ভেঙে যেত। তাই আপনার `form.css` আর `admin.css` থেকে আসল টোকেন নিয়ে লেখা হয়েছে। Awesome DESIGN.md শুধু অনুপ্রেরণার জন্য দেখতে পারেন।
- **Impeccable-এর ইনস্টল কমান্ড** এখন অফিশিয়ালি `npx impeccable install` (README অনুযায়ী)। এতে ডিজাইন হুকও যুক্ত হয়।
- **Taste Skill-এর ইনস্টল নাম** এখন `design-taste-frontend`, Node 22+ লাগে। এটা মূলত নতুন ল্যান্ডিং পেজ বানানোর টুল, তাই CLAUDE.md-তে শুধু নতুন পাবলিক সেকশনে সীমিত রাখা হয়েছে — অ্যাডমিন বা বিদ্যমান ফর্মে নয়।
- **Playwright** প্রজেক্ট-স্কোপে (`.mcp.json`) যুক্ত হবে, যাতে শুধু এই প্লাগিনে চলে। Windows-এ `cmd /c` র‍্যাপার লাগে।
- **QA লুপ** localhost-এর React অ্যাপের জন্য লেখা ছিল; এখানে WordPress অ্যাডমিন লগইন, 782px ব্রেকপয়েন্ট আর ফর্ম সাবমিটে আসল ইমেইল/টেলিগ্রাম যাওয়ার ঝুঁকি মাথায় রেখে লেখা।
- "Score 98/100" দাবিটা বাদ দেওয়া হয়েছে — এটা যাচাইযোগ্য কিছু না।

## ধাপগুলো (Windows)

1. Node.js 22+ এবং Claude Code ইনস্টল থাকতে হবে। লোকাল WordPress (LocalWP/XAMPP) চালু রাখুন, প্লাগিন সেখানে অ্যাক্টিভ থাকুক।
2. প্লাগিন ফোল্ডারে PowerShell খুলে:
   `powershell -ExecutionPolicy Bypass -File .\setup-claude.ps1`
   Impeccable জিজ্ঞেস করলে: Claude Code → this project → design hook: Yes।
3. `CLAUDE.md`-এর ৬ নম্বর সেকশনে `SITE` আর ফর্ম পেজের লিংক আপনার লোকাল সাইট অনুযায়ী বদলান।
4. ওই ফোল্ডারে `claude` চালান → `.mcp.json` অনুমোদন করুন → `/mcp` দিয়ে দেখুন `playwright` আছে।
5. একবার `/impeccable init` চালান (PRODUCT.md বানাবে)। `/impeccable document` চালাবেন না — এটা DESIGN.md বদলে দিতে পারে।
6. প্রথমবার Playwright ব্রাউজার খুললে wp-admin-এ নিজে লগইন করুন। প্রোফাইল সেভ থাকে, পরে আর লাগবে না। লোকাল সাইট https-এ সেলফ-সাইনড সার্টিফিকেট হলে `.mcp.json`-এর args-এ `"--ignore-https-errors"` যোগ করুন।

## কাজ শুরুর উদাহরণ

- `/impeccable critique the Billing students list`
- `/impeccable audit the free enrollment form`
- "web-design-guidelines দিয়ে weekend form-এর accessibility রিভিউ করো"

## আপলোডের আগে

প্লাগিন ফোল্ডার সার্ভারে ওয়েব থেকে পড়া যায়, তাই `CLAUDE.md`, `DESIGN.md`, `.claude/` ইত্যাদি লাইভে গেলে যে কেউ পড়তে পারবে। সবসময় `make-release.ps1` দিয়ে জিপ বানান — এটা প্লাগিন ফোল্ডারের পাশে `iqu-registration-<version>.zip` তৈরি করে, শুধু প্লাগিনের ফাইল নিয়ে।

## DESIGN.md-তে পাওয়া কয়েকটা বিষয় (আপনার সিদ্ধান্ত দরকার)

- **Submit বাটন:** সাদা লেখা গোল্ড গ্রেডিয়েন্টে কনট্রাস্ট মাত্র ১.৮৬–২.৫৭:১, দরকার ৪.৫:১। গাঢ় নেভি (#143f5a) লেখা দিলে ৫.৯৭:১ হয়।
- **Weekend কমলা (#f7941d)** সাদা লেখার জন্য হালকা (২.২৮:১)।

এগুলো Claude নিজে থেকে বদলাবে না; আপনাকে জিজ্ঞেস করবে।
