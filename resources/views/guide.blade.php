@verbatim
<!DOCTYPE html>
<html lang="he" dir="rtl">
<head>
<meta charset="utf-8">
<title>מדריך למשתמשת כפיים</title>
<meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Heebo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root,:root[data-theme]{color-scheme:light;--primary:#286E9A;--primary-dark:#1C5679;--primary-lighter:#E1EEF4;--secondary:#D6335F;--accent:#FDB92D;--accent-light:#FEF0D4;--bg:#EFEEE5;--surface:#fff;--text:#20241F;--muted:#55624F;--border:#DAD7C7;--sidebar:#1F5876}
*{box-sizing:border-box}
html{scroll-behavior:smooth;scroll-padding-top:20px}
body{margin:0;background:var(--bg);color:var(--text);font-family:'Heebo',system-ui,'Segoe UI',Arial,sans-serif;font-size:17px;line-height:1.7}
.layout{display:grid;grid-template-columns:300px minmax(0,1fr);max-width:1340px;margin:0 auto;gap:36px;padding:0 24px}
.toc{position:sticky;top:0;height:100vh;overflow-y:auto;padding:24px 0}
.toc-inner{background:var(--sidebar);color:#fff;border-radius:16px;padding:20px 14px}
.toc .kl{display:block;width:150px;height:auto;background:#fff;border-radius:12px;padding:8px 12px;margin:0 auto 16px}
.toc label{display:block;font-size:15px;font-weight:600;margin:0 6px 6px}
.toc input{width:100%;font:inherit;font-size:16px;padding:9px 12px;border:0;border-radius:10px;background:#fff;color:var(--text)}
#hits{font-size:14px;margin:8px 6px 0;min-height:1.6em}
#results{list-style:none;margin:4px 0 8px;padding:0}
#results a{display:block;padding:8px 10px;border-radius:9px;background:rgba(255,255,255,.1);margin-bottom:5px;color:#fff;text-decoration:none;font-size:15px;line-height:1.4}
#results small{display:block;color:#CFE2ED;font-size:13px}
.toc ol{list-style:none;margin:0;padding:0;counter-reset:t}
.toc ol a{display:flex;gap:10px;align-items:center;color:#fff;text-decoration:none;padding:6px 8px;border-radius:9px;font-size:15px;line-height:1.35;min-height:36px}
.toc ol a::before{counter-increment:t;content:counter(t);min-width:24px;text-align:center;font-size:13px;color:#CFE2ED;font-variant-numeric:tabular-nums}
.toc a:hover,.toc ol a.active{background:rgba(255,255,255,.16)}
.toc ol a.active{font-weight:600}
main{min-width:0;padding:24px 0 80px}
.hero{background:var(--surface);border:2px solid var(--primary);border-radius:20px;padding:40px 44px;position:relative;overflow:hidden}
.hero::after{content:"";position:absolute;left:-70px;top:-70px;width:220px;height:220px;border-radius:50%;border:34px solid var(--secondary)}
.hero h1{font-size:clamp(30px,4.2vw,44px);line-height:1.2;color:var(--primary-dark);margin:0 0 10px;font-weight:800;max-width:75%;text-wrap:balance}
.hero p{margin:0;color:var(--muted);max-width:62ch;width:75%;font-size:18px}
.chapter{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:34px 42px;margin-top:26px}
.chapter>h2{display:flex;align-items:center;gap:14px;font-size:28px;margin:0 0 6px;color:var(--primary-dark);line-height:1.3}
.num{background:var(--primary);color:#fff;min-width:40px;height:40px;border-radius:11px;font-size:18px;display:inline-flex;align-items:center;justify-content:center}
.lead-text{color:var(--muted);font-size:18px;margin:0 0 16px}
h3{font-size:21px;margin:32px 0 8px;line-height:1.35}
p{margin:8px 0 12px;max-width:75ch}
ul{padding-inline-start:22px;margin:8px 0 14px;max-width:75ch}
li{margin:5px 0}
ol.steps{counter-reset:s;list-style:none;padding:0;margin:10px 0 16px;max-width:75ch}
ol.steps>li{counter-increment:s;position:relative;padding-inline-start:42px;margin:10px 0;min-height:28px}
ol.steps>li::before{content:counter(s);position:absolute;inset-inline-start:0;top:1px;width:28px;height:28px;border-radius:50%;background:var(--accent);font-weight:700;font-size:14px;display:flex;align-items:center;justify-content:center}
b.ui{background:var(--primary-lighter);color:var(--primary-dark);font-weight:600;padding:1px 7px;border-radius:6px;box-decoration-break:clone;-webkit-box-decoration-break:clone}
figure{margin:18px 0 24px}
.shot{position:relative;width:100%;overflow:hidden;border-radius:12px;border:1px solid var(--border);cursor:zoom-in;background:var(--bg)}
.shot iframe,.big iframe{position:absolute;top:0;left:0;border:0;transform-origin:0 0;pointer-events:none;max-width:none}
.shot:focus-visible,summary:focus-visible,button:focus-visible,a:focus-visible,input:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
.frame{position:relative}
figure.tall .frame{max-height:640px;overflow:hidden;border-radius:12px;border-bottom:1px solid var(--border)}
.more{position:absolute;bottom:12px;left:50%;transform:translateX(-50%);background:var(--primary-dark);color:#fff;font-size:14px;padding:5px 14px;border-radius:999px;pointer-events:none;white-space:nowrap}
figure.small .frame{max-width:560px;margin:0 auto}
figure.phones>div{display:flex;gap:18px;flex-wrap:wrap;justify-content:center}
figure.phones .shot{width:240px}
figcaption{color:var(--muted);font-size:15px;margin-top:8px;text-align:center}
.note{border-radius:12px;padding:13px 18px;margin:16px 0;font-size:16px;border:1px solid}
.note strong:first-child{display:block}
.note.tip{background:#E6F7EC;border-color:#9BD5B0}.note.info{background:#E5EEFB;border-color:#A9C4EE}.note.warn{background:#FEF3C7;border-color:#E3B341}
.table-wrap{overflow-x:auto;border:1px solid var(--border);border-radius:12px;margin:12px 0 18px}
table{width:100%;border-collapse:collapse;font-size:16px}
th,td{text-align:start;padding:10px 14px;border-bottom:1px solid var(--border);vertical-align:top;min-width:120px}
tr:last-child td{border-bottom:0}
th{background:var(--bg);font-weight:600;font-size:15px}
.scn{border:1px solid var(--border);border-radius:12px;margin:10px 0;background:#FCFBF7}
.scn summary{cursor:pointer;padding:12px 18px;font-weight:600;font-size:17px;min-height:44px;list-style:none;display:flex;gap:12px;align-items:baseline}
.scn summary::-webkit-details-marker{display:none}
.scn summary::before{content:"+";color:var(--secondary);font-weight:800;font-size:20px;line-height:1;min-width:14px}
.scn[open] summary::before{content:"−"}
.scn[open] summary{color:var(--primary-dark)}
.scn-body{padding:0 44px 12px 18px}
.tools{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}
.tools button{font:inherit;font-size:16px;font-weight:600;min-height:44px;padding:8px 18px;border-radius:10px;border:1px solid var(--primary);background:#fff;color:var(--primary-dark);cursor:pointer}
.tocbtn,.backdrop{display:none}
#lightbox{position:fixed;inset:0;background:rgba(15,20,18,.9);display:none;z-index:100;overflow:auto;padding:30px 16px;cursor:zoom-out}
#lightbox.open{display:block}
#lightbox .big{position:relative;margin:0 auto;overflow:hidden;border-radius:8px;background:var(--bg)}
#lightbox button{z-index:2;position:fixed;top:14px;left:14px;background:#fff;color:#000;border:0;border-radius:50%;width:44px;height:44px;font-size:24px;cursor:pointer}
@media(max-width:1000px){
body{font-size:16px}html{scroll-padding-top:64px}
.layout{display:block;padding:0 12px}
.tocbtn{display:block;position:sticky;top:0;z-index:40;width:100%;background:var(--sidebar);color:#fff;border:0;font:inherit;font-weight:600;padding:12px 16px;min-height:48px;text-align:start;cursor:pointer}
.toc{position:fixed;top:0;bottom:0;right:0;width:min(330px,88vw);z-index:50;padding:0;background:var(--sidebar);visibility:hidden;transform:translateX(100%);transition:transform .2s,visibility .2s}
.toc-inner{border-radius:0}.toc ol a{min-height:44px}
.toc.open{visibility:visible;transform:none}
.backdrop.show{display:block;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:45}
.hero{padding:26px 20px}.hero h1,.hero p{max-width:100%;width:auto}.hero::after{display:none}
.chapter{padding:22px 16px}.chapter>h2{font-size:23px}
.scn-body{padding:0 16px 10px}
th,td{min-width:84px;padding:9px 10px}

figure.tall .frame{max-height:440px}figure.phones .shot{width:46%}
}
@media(prefers-reduced-motion:reduce){*{transition:none!important;scroll-behavior:auto!important}}
@media print{.toc,.tocbtn,.tools,.more{display:none!important}.layout{display:block}figure,.note,tr{break-inside:avoid}.chapter{border:0;padding:10px 0}figure.tall .frame{max-height:none}}
</style>
</head>
<body>
<button class="tocbtn" id="tocBtn" type="button" aria-expanded="false" aria-controls="toc">תוכן עניינים וחיפוש</button>
<div class="backdrop" id="backdrop"></div>
<div class="layout">
<nav class="toc" id="toc" aria-label="תוכן עניינים"><div class="toc-inner">
<svg class="kl" role="img" aria-label="כפיים" viewBox="0 0 900 380" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="klg" gradientUnits="userSpaceOnUse" x1="100" y1="0" x2="560" y2="0"><stop offset="0" stop-color="#286E9A"/><stop offset="1" stop-color="#348799"/></linearGradient></defs><path fill="#286E9A" d="M8 80A28.500 29 0 0 1 64 71L84 275Q63 268 45 280Z"/><circle cx="70" cy="315" r="26" fill="#DC3463"/><g fill="url(#klg)"><path fill-rule="evenodd" d="M157 71H277Q299 71 299 93V231Q299 265 265 265H139Q117 265 117 243V111Q117 71 157 71ZM183 121Q171 121 171 133V215H245V121Z"/><path d="M552 155V197C500 200 476 170 476 138C476 90 520 64 567 64C625 64 660 110 660 165C660 225 620 265 560 265H510Q497 265 497 252V235Q497 220 512 220H553C585 220 606 195 606 160C606 130 585 112 555 112C537 112 527 124 527 136C527 150 538 156 552 155Z"/><text x="361" y="336" font-size="42" text-anchor="middle" textLength="450" direction="rtl" font-family="Heebo,Arial,sans-serif">חווית תוכן מהדהדת</text></g><g stroke="#30809A" stroke-width="55" stroke-linecap="round"><path d="M349 93L354 150"/><path d="M432 93L427 150"/></g><path fill="#DC3463" d="M665 76A110 110 0 1 1 657 266Q676 243 683 216A55 55 0 1 0 686 127Q680 98 665 76Z"/><circle cx="716" cy="172" r="16" fill="#348799"/><g fill="none" stroke="#FBA92F" stroke-width="9" stroke-linecap="round"><path d="M648 34A155 155 0 0 1 816 59M825 69h.1M836 82L847 98M859 126A155 155 0 0 1 831 276M807 299A155 155 0 0 1 637 311M626 303h.1"/></g></svg>
<label for="q">חיפוש במדריך</label>
<input id="q" type="search" placeholder="למשל: צ'ק חזר" autocomplete="off">
<div id="hits" aria-live="polite"></div><ul id="results"></ul>
<ol id="chapters">
<li><a href="#start">איך משתמשים במדריך</a></li>
<li><a href="#login">כניסה למערכת</a></li>
<li><a href="#layout">מבנה המסך</a></li>
<li><a href="#dashboard">מסך העבודה</a></li>
<li><a href="#leads">לידים: רשימה והוספה</a></li>
<li><a href="#lead">כרטיס ליד</a></li>
<li><a href="#customers">לקוחות: רשימה והוספה</a></li>
<li><a href="#customer">כרטיס לקוחה</a></li>
<li><a href="#deals">עסקאות</a></li>
<li><a href="#documents">מסמכים וחתימות</a></li>
<li><a href="#payments">תשלומים וקבלות</a></li>
<li><a href="#collections">גבייה ותשלומים</a></li>
<li><a href="#subscriptions">מנויים</a></li>
<li><a href="#materials">שליחת חומרים</a></li>
<li><a href="#mailing">רשימות תפוצה</a></li>
<li><a href="#suppliers">ספקים, הוצאות ודוח</a></li>
<li><a href="#catalog">קטלוג</a></li>
<li><a href="#config">הגדרות מערכת</a></li>
<li><a href="#import">יבוא נתונים מאקסל</a></li>
<li><a href="#users">משתמשות והרשאות</a></li>
<li><a href="#activity">יומן פעילות וחיפוש</a></li>
<li><a href="#stories">תרחישים מקצה לקצה</a></li>
<li><a href="#routine">שגרת עבודה</a></li>
<li><a href="#messages">הודעות מערכת</a></li>
</ol></div></nav>
<main>
<header class="hero"><h1>המדריך המלא למערכת כפיים</h1>
<p>24 פרקים, 159 תרחישים ו-101 מסכים מהמערכת. כל תרחיש נפתח בלחיצה.</p>
<div class="tools"><button type="button" id="openAll">פתיחת כל התרחישים</button><button type="button" id="closeAll">סגירת כל התרחישים</button></div></header>
<section class="chapter" id="start"><h2><span class="num">1</span>איך משתמשים במדריך</h2>
<p class="lead-text">המדריך מסביר כל מסך, ואחריו את התרחישים שעשויים לקרות בו: מה רואים, למה זה קורה ומה עושים.</p>
<ul>
<li><strong>מחפשים משהו מסוים?</strong> כותבים מילה בתיבת החיפוש שבתוכן העניינים. החיפוש עובר על כל הפרקים והתרחישים.</li>
<li><strong>קיבלתם הודעת שגיאה?</strong> פרק <b class="ui">הודעות מערכת</b> מרכז את ההודעות לפי נוסח, עם הסבר ופתרון.</li>
<li><strong>עובדת חדשה?</strong> כדאי לקרוא ברצף את הפרקים עד <b class="ui">תשלומים וקבלות</b>, ואז את <b class="ui">שגרת עבודה</b>.</li>
<li>לחיצה על כל תמונה מגדילה אותה.</li>
</ul>
<div class="note info"><strong>הנתונים בתמונות מומצאים</strong>כל בתי הספר, השמות, הטלפונים והסכומים הם נתוני הדגמה. גם מפתחות החיבור שבתמונות אינם אמיתיים.</div>
<h3>המסלול המלא, מפנייה ועד חומרים</h3>
<ol class="steps">
<li><strong>ליד</strong> נכנס מדף הנחיתה או נרשם ידנית.</li>
<li><strong>הצעת מחיר</strong> נשלחת מכרטיס הליד.</li>
<li><strong>אישור ההצעה</strong> בטופס המקוון הופך את הליד ללקוחה, פותח עסקה, ושולח טופס הזמנה וחוזה במייל אחד. הכול אוטומטי.</li>
<li><strong>חתימה</strong> של הלקוחה על טופס ההזמנה והחוזה.</li>
<li><strong>חשבונית</strong> מופקת ב-SUMIT ונשלחת לגורם החשבונאי.</li>
<li><strong>תשלום וקבלה</strong>: אשראי, הוראת קבע, העברה או צ'קים.</li>
<li><strong>חומרים</strong> נשלחים במייל, והלקוחה מאשרת שקיבלה.</li>
</ol>
<p>אפשר גם לעבוד ידנית ולדלג על חלק מהשלבים. התרחישים בכל פרק מסבירים איך.</p>
<h3>מילון מונחים קצר</h3>
<div class="table-wrap"><table><thead><tr><th>מונח</th><th>משמעות</th></tr></thead><tbody>
<tr><td>ליד</td><td>בית ספר שפנה ועדיין לא רכש.</td></tr>
<tr><td>לקוחה</td><td>בית ספר שרכש, או שנרשם ידנית כלקוחה. לכל בית ספר כרטיס לקוחה אחד.</td></tr>
<tr><td>עסקה</td><td>רכישה אחת. יכולה לכלול כמה תוכניות ומארזים.</td></tr>
<tr><td>מארז</td><td>כמה תוכניות שנמכרות יחד במחיר אחד.</td></tr>
<tr><td>מנוי</td><td>מארז שנתי: 10 תוכניות חודשיות, עם יומן אספקה.</td></tr>
<tr><td>פרימיום</td><td>תוכנית שמנויה פעילה מקבלת עליה 10% הנחה אוטומטית.</td></tr>
<tr><td>עוסק</td><td>העסק שממנו יוצאת החשבונית: עוסק פטור, עוסק מורשה או חברה.</td></tr>
<tr><td>גורם חשבונאי</td><td>איש הקשר שמקבל חשבוניות, קבלות וקישורי תשלום.</td></tr>
<tr><td>SUMIT</td><td>מערכת החשבוניות והסליקה.</td></tr>
<tr><td>Smove</td><td>מערכת הדיוור שדרכה יוצאים כל המיילים.</td></tr>
</tbody></table></div>
</section>
<section class="chapter" id="login"><h2><span class="num">2</span>כניסה למערכת</h2>
<p class="lead-text">נכנסים עם האימייל והסיסמה שקיבלתם ממנהלת המערכת.</p>
<figure><div class="frame"><div class="shot" data-s="login" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="מסך הכניסה, הגדלה"></div></div><figcaption>מסך הכניסה</figcaption></figure>
<ol class="steps">
<li>מקלידים אימייל וסיסמה.</li>
<li>במחשב אישי אפשר לסמן <b class="ui">זכרי אותי</b>. במחשב משותף עדיף לא לסמן.</li>
<li>לוחצים <b class="ui">כניסה</b>.</li>
</ol>
<h3>תרחישים</h3>
<details class="scn" id="s1"><summary>הופיע "אימייל או סיסמה שגויים"</summary><div class="scn-body">
<p>בודקים שהמקלדת באנגלית, ש-Caps Lock כבוי ושאין רווח מיותר בסוף האימייל.</p>
<p>אם שכחתם את הסיסמה, פונים למי שמנהלת את המשתמשות. אין במסך הכניסה "שכחתי סיסמה": הסיסמה מתאפסת מתוך <b class="ui">משתמשות והרשאות</b>.</p>
<figure><div class="frame"><div class="shot" data-s="login-bad" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="הודעה על פרטי כניסה שגויים, הגדלה"></div></div><figcaption>הודעה על פרטי כניסה שגויים</figcaption></figure>
</div></details>
<details class="scn" id="s2"><summary>הופיע "יותר מדי ניסיונות התחברות. נסו שוב בעוד X דקות"</summary><div class="scn-body">
<p>אחרי כמה ניסיונות שגויים המערכת נחסמת לכמה דקות. ממתינים את הזמן שכתוב בהודעה ומנסים שוב. ניסיונות נוספים בזמן החסימה לא יעזרו.</p>
</div></details>
<details class="scn" id="s3"><summary>הופיע "המשתמשת אינה פעילה. פנו לבעלת העסק"</summary><div class="scn-body">
<p>המשתמשת הושבתה. מי שיש לה הרשאה לניהול משתמשות יכולה להפעיל אותה שוב.</p>
</div></details>
<details class="scn" id="s4"><summary>המערכת ביקשה להתחבר שוב באמצע העבודה</summary><div class="scn-body">
<p>אחרי כשעתיים בלי פעילות החיבור מסתיים. נכנסים שוב. מה שלא נשמר לפני כן צריך להקליד מחדש, ולכן שומרים לפני שעוזבים את המחשב.</p>
</div></details>
<details class="scn" id="s5"><summary>אין לי משתמשת</summary><div class="scn-body">
<p>אי אפשר להירשם לבד. מנהלת מוסיפה משתמשת ומוסרת סיסמה ראשונית.</p>
</div></details>
</section>
<section class="chapter" id="layout"><h2><span class="num">3</span>מבנה המסך</h2>
<p class="lead-text">התפריט מימין, שורת הכלים למעלה, והודעות המערכת בפינה השמאלית העליונה.</p>
<h3>מה יש בכל מסך</h3>
<ul>
<li><strong>תפריט צד</strong>: מציג רק את הדפים שיש לכם הרשאה לראות.</li>
<li><strong>שביל ניווט</strong> מעל הכותרת: לחיצה מחזירה שלב אחורה, למשל מעסקה ללקוחה.</li>
<li><strong>זכוכית מגדלת</strong>: חיפוש מהיר מכל מסך.</li>
<li><strong>פעמון</strong>: תקלות ועיכובים שדורשים טיפול. המספר האדום הוא כמות ההתרעות הפתוחות.</li>
<li><strong>יציאה</strong>: מסיימת את החיבור.</li>
</ul>
<figure><div class="frame"><div class="shot" data-s="search-pop" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חיפוש מהיר מכל מסך, הגדלה"></div></div><figcaption>חיפוש מהיר מכל מסך</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="bell" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חלונית ההתרעות, הגדלה"></div></div><figcaption>חלונית ההתרעות</figcaption></figure>
<h3>צבעי ההודעות</h3>
<div class="table-wrap"><table><thead><tr><th>צבע</th><th>משמעות</th></tr></thead><tbody>
<tr><td>ירוק</td><td>הפעולה הצליחה.</td></tr>
<tr><td>כתום</td><td>בוצע, אבל יש משהו לבדוק.</td></tr>
<tr><td>אדום</td><td>הפעולה לא בוצעה. קוראים את הסיבה ומתקנים.</td></tr>
<tr><td>כחול</td><td>מידע.</td></tr>
</tbody></table></div>
<p>רוב ההודעות נעלמות אחרי כמה שניות. הודעה חשובה נשארת עד שלוחצים על ×.</p>
<h3>בטלפון</h3>
<p>התפריט נפתח בלחיצה על שלושת הקווים. כל הפעולות זמינות גם בטלפון. טבלאות רחבות גוללים הצידה.</p>
<figure class="phones"><div><div class="shot" data-s="m-home" style="aspect-ratio:390/800" tabindex="0" role="button" aria-label="מסך העבודה, התפריט וכרטיס ליד בטלפון, הגדלה"></div><div class="shot" data-s="m-menu" style="aspect-ratio:390/800" tabindex="0" role="button" aria-label="מסך העבודה, התפריט וכרטיס ליד בטלפון, הגדלה"></div><div class="shot" data-s="m-lead" style="aspect-ratio:390/800" tabindex="0" role="button" aria-label="מסך העבודה, התפריט וכרטיס ליד בטלפון, הגדלה"></div></div><figcaption>מסך העבודה, התפריט וכרטיס ליד בטלפון</figcaption></figure>
<h3>תרחישים</h3>
<details class="scn" id="s6"><summary>בתפריט חסר לי דף שאחרים רואים</summary><div class="scn-body">
<p>אין לתפקיד שלכם הרשאת צפייה בדף. מבקשים ממי שמנהלת את ההרשאות.</p>
<figure><div class="frame"><div class="shot" data-s="role-sales" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="כך נראה מסך העבודה למי שיש לה הרשאה ללידים בלבד: בלי סכומים ובלי דפי לקוחות, הגדלה"></div></div><figcaption>כך נראה מסך העבודה למי שיש לה הרשאה ללידים בלבד: בלי סכומים ובלי דפי לקוחות</figcaption></figure>
</div></details>
<details class="scn" id="s7"><summary>לחצתי על שמירה והופיע "אין לך הרשאת עריכה בדף"</summary><div class="scn-body">
<p>יש לכם צפייה בלבד. הכפתורים מוצגים, אבל שום שינוי לא נשמר.</p>
<figure><div class="frame"><div class="shot" data-s="role-viewonly" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="ניסיון לשמור בלי הרשאת עריכה, הגדלה"></div></div><figcaption>ניסיון לשמור בלי הרשאת עריכה</figcaption></figure>
</div></details>
<details class="scn" id="s8"><summary>מה עושים עם התרעה בפעמון</summary><div class="scn-body">
<ol class="steps">
<li>לוחצים עליה כדי להגיע לעסקה, ללקוחה או ליומן הפעילות.</li>
<li>מטפלים בסיבה. ברוב המקרים שולחים או מפיקים שוב.</li>
<li>בהתרעה על תקלה מול SUMIT או Smove לוחצים <b class="ui">טופל</b>. התרעות אחרות, כמו "נתונים חדשים ממתינים לאישור", נעלמות מעצמן אחרי הטיפול.</li>
</ol>
</div></details>
<details class="scn" id="s9"><summary>בפעמון כתוב "הכול תקין. אין תקלות או עיכובים בתהליכים."</summary><div class="scn-body">
<p>אין מה לעשות. זה המצב הרצוי.</p>
</div></details>
</section>
<section class="chapter" id="dashboard"><h2><span class="num">4</span>מסך העבודה</h2>
<p class="lead-text">המסך שפותחים בבוקר: מה דחוף, כמה נמכר וכמה עוד לא נגבה.</p>
<figure class="tall"><div class="frame"><div class="shot" data-s="home" style="aspect-ratio:1360/2339" tabindex="0" role="button" aria-label="מסך העבודה המלא, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>מסך העבודה המלא</figcaption></figure>
<h3>צ'קים לפירעון</h3>
<p>הכרטיס מופיע רק כשהגיע מועד הפירעון של צ'ק.</p>
<figure><div class="frame"><div class="shot" data-s="home-checks" style="aspect-ratio:1044/205" tabindex="0" role="button" aria-label="צ&#x27;ק שהגיע מועדו, הגדלה"></div></div><figcaption>צ'ק שהגיע מועדו</figcaption></figure>
<ul>
<li>הכסף נכנס לחשבון: <b class="ui">נפרע — הפקת קבלה</b>. הקבלה מופקת ונשלחת ללקוחה.</li>
<li>עוד לא: <b class="ui">עדיין לא — להזכיר מחר</b>. הכרטיס יחזור למחרת.</li>
</ul>
<div class="note warn"><strong>בודקים בבנק לפני שמסמנים</strong>הקבלה יוצאת ללקוחה מיד. אם הצ'ק חזר, לא מסמנים נפרע.</div>
<h3>הצעות מחיר שאושרו</h3>
<p>כשלקוחה מאשרת הצעת מחיר ששלחתם לליד, הכרטיס מספר מה כבר קרה.</p>
<figure><div class="frame"><div class="shot" data-s="home-quotes" style="aspect-ratio:1044/306" tabindex="0" role="button" aria-label="הצעת מחיר שאושרה, והמסמכים כבר נשלחו, הגדלה"></div></div><figcaption>הצעת מחיר שאושרה, והמסמכים כבר נשלחו</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>מה כתוב</th><th>מה עושים</th></tr></thead><tbody>
<tr><td>טופס ההזמנה והחוזה נשלחו אליה במייל אחד</td><td>אין צורך לשלוח. מחכים לחתימה ולוחצים <b class="ui">סימון כטופל</b>.</td></tr>
<tr><td>לקוחה קיימת עם נתונים חדשים, ממתינים לאישור</td><td>לוחצים <b class="ui">לעסקה</b>, בודקים את הנתונים ומאשרים.</td></tr>
<tr><td>טופס ההזמנה והחוזה לא נשלחו</td><td>לוחצים <b class="ui">לעסקה</b>, מתקנים את הסיבה ושולחים משם.</td></tr>
</tbody></table></div>
<h3>בחירת תקופה</h3>
<p>כפתורי התקופה משנים את המכירות, התקבולים, הלידים והתוכניות. יתרת הגבייה ומספר הלידים הפתוחים הם תמיד נכון להיום.</p>
<figure><div class="frame"><div class="shot" data-s="home-range" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="בחירה ב&quot;טווח תאריכים&quot; פותחת שני שדות תאריך, הגדלה"></div></div><figcaption>בחירה ב"טווח תאריכים" פותחת שני שדות תאריך</figcaption></figure>
<h3>כספים</h3>
<figure><div class="frame"><div class="shot" data-s="home-money" style="aspect-ratio:1056/341" tabindex="0" role="button" aria-label="פס הכספים, הגדלה"></div></div><figcaption>פס הכספים</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>נתון</th><th>מה נכלל</th></tr></thead><tbody>
<tr><td>מכירות בתקופה</td><td>עסקאות לפי תאריך הרכישה, בלי עסקאות שבוטלו.</td></tr>
<tr><td>התקבל בפועל</td><td>כסף שנכנס. צ'ק נספר רק אחרי שסומן כנפרע.</td></tr>
<tr><td>יתרת גבייה כוללת</td><td>כל מה שעוד לא שולם.</td></tr>
<tr><td>באיחור — לתזכר</td><td>המועד עבר, ואין צ'ק או הוראת קבע שמכסים.</td></tr>
<tr><td>טרם הגיע המועד</td><td>עוד לא צריך לגבות.</td></tr>
<tr><td>מכוסה</td><td>צ'קים שהתקבלו והוראות קבע פעילות.</td></tr>
</tbody></table></div>
<p>לחיצה על כל מספר פותחת את הרשימה שמרכיבה אותו, ומשם נכנסים לעסקה.</p>
<figure><div class="frame"><div class="shot" data-s="home-drill" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="לחיצה על &quot;באיחור — לתזכר&quot;, הגדלה"></div></div><figcaption>לחיצה על "באיחור — לתזכר"</figcaption></figure>
<h3>ממתין לטיפול</h3>
<figure class="small"><div class="frame"><div class="shot" data-s="home-todo" style="aspect-ratio:638/588" tabindex="0" role="button" aria-label="רשימת המשימות הפתוחות, הגדלה"></div></div><figcaption>רשימת המשימות הפתוחות</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>פריט</th><th>מתי מופיע</th><th>מתי נעלם</th></tr></thead><tbody>
<tr><td>ליד חדש שטרם טופל</td><td>עברו 24 שעות ועוד לא נעשה בליד דבר</td><td>כשמתעדים שיחה או Follow Up, שולחים הצעת מחיר או משנים סטטוס</td></tr>
<tr><td>לחזור ל... — Follow Up</td><td>הגיע המועד שנקבע בליד</td><td>כשמתעדים Follow Up חדש</td></tr>
<tr><td>תזכורת אישית</td><td>לפי תאריך היעד</td><td>כשמסמנים <b class="ui">הושלם</b></td></tr>
<tr><td>לשלוח חוזה</td><td>הצעת מחיר אושרה</td><td>כשהחוזה נשלח</td></tr>
<tr><td>משימת גבייה</td><td>הטופס והחוזה נחתמו, או שהופקה חשבונית, והגיע תאריך צפי התשלום</td><td>כשהעסקה שולמה או מכוסה בצ'קים</td></tr>
<tr><td>להפיק קבלה</td><td>נרשם תשלום בלי קבלה</td><td>כשהקבלה הופקה</td></tr>
<tr><td>לשלוח חומרים</td><td>הופקה חשבונית, ויש בעסקה תוכנית שעוד לא נשלחו לה חומרים</td><td>כשהחומרים נשלחו</td></tr>
<tr><td>חומרים שלא אושרו</td><td>הלקוחה לא לחצה "קיבלתי"</td><td>כשהיא מאשרת או כשמסמנים <b class="ui">סימון כטופל</b></td></tr>
</tbody></table></div>
<p>התגית בצד מציגה את הדחיפות: באיחור, היום, מחר או סוג הפעולה.</p>
<h3>דחיית משימה או סימון כטופלה</h3>
<p>ליד כל משימה, במסך העבודה ובפעמון, יש אייקון קטן של לוח שנה. לחיצה עליו פותחת את החלון "עדכון משימה".</p>
<div class="table-wrap"><table><thead><tr><th>בחירה</th><th>מה קורה</th></tr></thead><tbody>
<tr><td><b class="ui">דחייה למחר</b></td><td>המשימה יורדת מהרשימה וחוזרת מחר.</td></tr>
<tr><td>תאריך יעד אחר</td><td>בוחרים תאריך ולוחצים <b class="ui">שמירה</b>. המשימה חוזרת באותו יום.</td></tr>
<tr><td><b class="ui">✓ טופל</b></td><td>המשימה יורדת מהרשימה ולא חוזרת.</td></tr>
</tbody></table></div>
<div class="note info"><strong>הדחייה חלה על כולן</strong>המשימה יורדת מהרשימה אצל כל מי שרואה אותה, והפעולה נרשמת ביומן הפעילות.</div>
<h3>מנויות ותוכניות</h3>
<figure class="small"><div class="frame"><div class="shot" data-s="home-subs" style="aspect-ratio:410/278" tabindex="0" role="button" aria-label="מנויות: פעילות, ביטולים והתוכניות שסומנו כנשלחו החודש, הגדלה"></div></div><figcaption>מנויות: פעילות, ביטולים והתוכניות שסומנו כנשלחו החודש</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="home-programs" style="aspect-ratio:1044/409" tabindex="0" role="button" aria-label="מכירות והתעניינות לפי תוכנית. אפשר לבחור עד 8 תוכניות להשוואה, הגדלה"></div></div><figcaption>מכירות והתעניינות לפי תוכנית. אפשר לבחור עד 8 תוכניות להשוואה</figcaption></figure>
<h3>תרחישים</h3>
<details class="scn" id="s10"><summary>"מכירות בתקופה" גדול מ"התקבל בפועל"</summary><div class="scn-body">
<p>זה תקין. מכירה נספרת ביום הרכישה, וכסף נספר ביום שהתקבל. עסקה מדצמבר ששולמה בינואר תופיע בכל חודש בשורה אחרת.</p>
</div></details>
<details class="scn" id="s11"><summary>קיבלתי צ'קים, והסכום לא מופיע ב"התקבל בפועל"</summary><div class="scn-body">
<p>צ'ק נספר רק אחרי פירעון. עד אז הוא מופיע תחת "מכוסה".</p>
</div></details>
<details class="scn" id="s12"><summary>עסקה ישנה לא מופיעה בנתונים</summary><div class="scn-body">
<p>עסקאות שסומנו <b class="ui">עסקת עבר — לא דורשת טיפול</b>, כולל עסקאות שיובאו מאקסל, לא נכללות בסיכומים ולא יוצרות משימות. מנוי של שנת הלימודים הנוכחית נספר תמיד.</p>
</div></details>
<details class="scn" id="s13"><summary>משימת גבייה חוזרת כל הזמן</summary><div class="scn-body">
<p>היא מתחדשת פעם בשבוע עד שהעסקה משולמת. אם הכסף כבר התקבל, רושמים את התשלום בעסקה. אם סוכם על מועד מאוחר יותר, מעדכנים בעסקה את <b class="ui">תאריך צפי תשלום</b>, והמשימה תחזור רק אז.</p>
</div></details>
<details class="scn" id="s14"><summary>סימנתי משימת גבייה כטופלה, והעסקה עדיין לא שולמה</summary><div class="scn-body">
<p>המשימה לא תחזור לבד, אבל החוב ממשיך להופיע בסכומי הגבייה. כדי לקבל שוב תזכורת, משנים בעסקה את <b class="ui">תאריך צפי תשלום</b>.</p>
</div></details>
<details class="scn" id="s15"><summary>הופיע "אין לך הרשאה לשנות את המשימה הזו"</summary><div class="scn-body">
<p>כדי לדחות משימה או לסמן אותה כטופלה צריך הרשאת עריכה בדף שהיא שייכת אליו. למשל, למשימת גבייה צריך עריכה בדף <b class="ui">גבייה ותשלומים</b>. תזכורת אישית שלכם אפשר לשנות תמיד.</p>
</div></details>
<details class="scn" id="s16"><summary>אני לא רואה סכומים</summary><div class="scn-body">
<p>סכומים מוצגים רק למי שיש לה הרשאת צפייה בדף <b class="ui">גבייה ותשלומים</b>.</p>
</div></details>
<details class="scn" id="s17"><summary>מתי נשלח מייל הבוקר</summary><div class="scn-body">
<p>בימים ראשון עד חמישי בשעה 08:00, לכל משתמשת שיש לה תזכורות או משימות גבייה חדשות. מי שאין לה תזכורות לא מקבלת מייל.</p>
</div></details>
</section>
<section class="chapter" id="leads"><h2><span class="num">5</span>לידים: רשימה והוספה</h2>
<p class="lead-text">כל בתי הספר שפנו ועדיין לא רכשו.</p>
<figure><div class="frame"><div class="shot" data-s="leads" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="רשימת הלידים, הגדלה"></div></div><figcaption>רשימת הלידים</figcaption></figure>
<ul>
<li>הסינון לפי עיר, מקור, סטטוס ותוכנית מאפשר לבחור כמה ערכים יחד.</li>
<li>שורה מודגשת עם כוכב: התעניינות במנוי.</li>
<li>תגית <b class="ui">לקוחה קיימת</b>: רכישה נוספת של בית ספר שכבר רכש בעבר.</li>
<li>לידים שנסגרו ללא מכירה מוסתרים. כדי לראות אותם בוחרים את הסטטוס הזה בסינון.</li>
</ul>
<h3>הוספת ליד</h3>
<figure><div class="frame"><div class="shot" data-s="lead-new" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חלון ליד חדש, הגדלה"></div></div><figcaption>חלון ליד חדש</figcaption></figure>
<ol class="steps">
<li>לוחצים <b class="ui">+ ליד חדש</b>.</li>
<li>ממלאים דוא"ל וטלפון. שניהם חובה.</li>
<li>מוסיפים שם בית ספר, איש קשר, מקור פנייה והערות, אם ידועים.</li>
<li>ב<b class="ui">תוכניות מבוקשות</b> מסמנים תוכניות ומארזים שהיא התעניינה בהם. אפשר לסמן כמה.</li>
<li>שומרים. הליד משויך למי שפתחה אותו, והכרטיס שלו נפתח מיד.</li>
</ol>
<h3>תרחישים</h3>
<details class="scn" id="s18"><summary>פנתה אליי מישהי ואין לי עדיין שם של בית ספר</summary><div class="scn-body">
<p>שומרים עם דוא"ל וטלפון בלבד ומשלימים אחר כך בכרטיס הליד. בלי שם בית ספר אי אפשר להוסיף אנשי קשר, לשלוח הצעת מחיר או להמיר ללקוחה.</p>
</div></details>
<details class="scn" id="s19"><summary>יש לי רק טלפון, בלי מייל</summary><div class="scn-body">
<p>המערכת לא תשמור ליד בלי דוא"ל. מבקשים את הכתובת. היא נחוצה ממילא לשליחת הצעת המחיר.</p>
<figure><div class="frame"><div class="shot" data-s="lead-errors" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="שגיאות מסומנות מתחת לשדה, הגדלה"></div></div><figcaption>שגיאות מסומנות מתחת לשדה</figcaption></figure>
</div></details>
<details class="scn" id="s20"><summary>הופיע "כדי לשמור שם איש קשר יש למלא גם שם בית ספר"</summary><div class="scn-body">
<p>איש קשר שייך לבית ספר. ממלאים שם בית ספר, או מוחקים את שם איש הקשר ורושמים אותו בהערות.</p>
</div></details>
<details class="scn" id="s21"><summary>הופיע "קיים כבר ליד עבור..."</summary><div class="scn-body">
<p>בית הספר כבר רשום כליד. הפנייה נרשמה בליד הקיים ולא נוצר כפול. מחפשים את הליד הקיים וממשיכים בו.</p>
</div></details>
<details class="scn" id="s22"><summary>הופיע "כפילות אפשרית: קיים כבר בית ספר בשם דומה"</summary><div class="scn-body">
<p>הליד <strong>כן נוצר</strong>. זו אזהרה בלבד. בודקים אם מדובר באותו בית ספר. אם כן, ממשיכים בליד הוותיק וסוגרים את החדש בסטטוס "נסגר ללא מכירה".</p>
<figure><div class="frame"><div class="shot" data-s="lead-fuzzy" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="הליד נוצר, ולצידו אזהרה על שם דומה, הגדלה"></div></div><figcaption>הליד נוצר, ולצידו אזהרה על שם דומה</figcaption></figure>
</div></details>
<details class="scn" id="s23"><summary>הופיע חלון "לקוחה קיימת"</summary><div class="scn-body">
<figure><div class="frame"><div class="shot" data-s="lead-existing" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="בית הספר כבר לקוחה: שלוש אפשרויות, הגדלה"></div></div><figcaption>בית הספר כבר לקוחה: שלוש אפשרויות</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>בחירה</th><th>מתי</th></tr></thead><tbody>
<tr><td><b class="ui">כן, לפתוח ליד למעקב</b></td><td>היא רוצה לרכוש משהו נוסף, ותרצו לנהל מעקב והצעת מחיר.</td></tr>
<tr><td><b class="ui">לא, רק לרשום פנייה חוזרת</b></td><td>שאלה או בירור. הפנייה נרשמת ולא נפתח ליד.</td></tr>
<tr><td><b class="ui">לכרטיס הלקוחה</b></td><td>רוצים לבדוק קודם, או לפתוח לה עסקה ישירות.</td></tr>
</tbody></table></div>
</div></details>
<details class="scn" id="s24"><summary>ליד נכנס לבד מדף הנחיתה</summary><div class="scn-body">
<p>הוא מופיע בסטטוס "חדש" עם מקור "דף נחיתה". הפונה מקבלת אוטומטית מייל אישור קליטה, אם התבנית שלו פעילה.</p>
</div></details>
<details class="scn" id="s25"><summary>פניות מדף הנחיתה הפסיקו להגיע</summary><div class="scn-body">
<p>בודקים ב<b class="ui">הגדרות מערכת</b>, בלשונית <b class="ui">אינטגרציות</b>, שדף הנחיתה פעיל ושהסוד זהה לזה שמוגדר בדף עצמו.</p>
</div></details>
<details class="scn" id="s26"><summary>איך מוחקים ליד</summary><div class="scn-body">
<p>אין מחיקת ליד. משנים את הסטטוס ל"נסגר ללא מכירה", והוא יורד מהרשימה.</p>
</div></details>
</section>
<section class="chapter" id="lead"><h2><span class="num">6</span>כרטיס ליד</h2>
<p class="lead-text">כל הטיפול בפנייה במקום אחד: פרטים, שיחות, תזכורות, הצעות מחיר וסטטוס.</p>
<figure class="tall"><div class="frame"><div class="shot" data-s="lead" style="aspect-ratio:1360/1853" tabindex="0" role="button" aria-label="כרטיס ליד מלא, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>כרטיס ליד מלא</figcaption></figure>
<h3>פרטי הפנייה</h3>
<figure class="tall"><div class="frame"><div class="shot" data-s="lead-inquiry" style="aspect-ratio:524/895" tabindex="0" role="button" aria-label="מקור, הערות, מטפלת ותוכניות מבוקשות, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>מקור, הערות, מטפלת ותוכניות מבוקשות</figcaption></figure>
<p>לכל חלק יש כפתור שמירה משלו: <b class="ui">שמירת פרטי הפנייה</b>, <b class="ui">עדכון שיוך</b> ו<b class="ui">שמירת המלל</b>. שומרים כל חלק לפני שעוברים לחלק הבא.</p>
<p>התוכניות המבוקשות משמשות לסינון, לרשימות התפוצה ולמילוי מראש של הצעת המחיר.</p>
<h3>סטטוס הליד</h3>
<figure class="small"><div class="frame"><div class="shot" data-s="lead-status" style="aspect-ratio:524/335" tabindex="0" role="button" aria-label="הרמזור של הליד, הגדלה"></div></div><figcaption>הרמזור של הליד</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>צבע</th><th>סטטוס</th><th>מתי</th></tr></thead><tbody>
<tr><td>צהוב</td><td>חדש / בתהליך מכירה</td><td>עוד בטיפול. אפשר להוסיף תת-סטטוס, למשל "ממתינה לשיחה חוזרת".</td></tr>
<tr><td>ירוק</td><td>מוכנה לסגור / רוצה לרכוש</td><td>הגיע הזמן להצעת מחיר.</td></tr>
<tr><td>אדום</td><td>נסגר ללא מכירה</td><td>לא רלוונטי כרגע.</td></tr>
</tbody></table></div>
<p>תת-סטטוס נשמר רק בצהוב. במעבר לירוק או לאדום הוא נמחק.</p>
<h3>תיעוד ומעקב</h3>
<figure class="small"><div class="frame"><div class="shot" data-s="lead-timeline" style="aspect-ratio:524/545" tabindex="0" role="button" aria-label="היסטוריית הפעילות, הגדלה"></div></div><figcaption>היסטוריית הפעילות</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>כפתור</th><th>למה הוא משמש</th></tr></thead><tbody>
<tr><td><b class="ui">+ תיעוד אינטראקציה</b></td><td>מה כבר קרה: שיחה, פגישה או מייל.</td></tr>
<tr><td><b class="ui">+ Follow Up חדש</b></td><td>מה סוכם ומתי לחזור. המועד הבא מופיע במסך העבודה.</td></tr>
<tr><td><b class="ui">+ הוספת תזכורת</b></td><td>משימה אישית עם תאריך, למשל "לשלוח סרטון".</td></tr>
</tbody></table></div>
<figure><div class="frame"><div class="shot" data-s="lead-interaction" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="תיעוד שיחה, הגדלה"></div></div><figcaption>תיעוד שיחה</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="lead-followup" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="קביעת מועד לחזרה, הגדלה"></div></div><figcaption>קביעת מועד לחזרה</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="lead-reminder" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="תזכורת אישית, הגדלה"></div></div><figcaption>תזכורת אישית</figcaption></figure>
<h3>אנשי קשר</h3>
<figure><div class="frame"><div class="shot" data-s="lead-contact" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="הוספת איש קשר, הגדלה"></div></div><figcaption>הוספת איש קשר</figcaption></figure>
<p>אפשר לרשום שני טלפונים ושתי כתובות דוא"ל. מסמנים <b class="ui">איש קשר ראשי</b> למי שתקבל את הצעת המחיר, ו<b class="ui">גורם חשבונאי</b> למי שתקבל חשבוניות.</p>
<p>תגית ירוקה <b class="ui">Smove</b> אומרת שאיש הקשר נמצא ברשימת הדיוור. תגית כתומה <b class="ui">ממתין ל־Smove</b> אומרת שהוא יתווסף לבד כש-Smove יחזור לפעול.</p>
<h3>הצעת מחיר</h3>
<figure><div class="frame"><div class="shot" data-s="lead-quote" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="יצירת הצעת מחיר, הגדלה"></div></div><figcaption>יצירת הצעת מחיר</figcaption></figure>
<ol class="steps">
<li>לוחצים <b class="ui">+ הצעת מחיר</b>.</li>
<li>בוחרים מספר כיתות בשנתון. המחיר מתעדכן לפי המחירון.</li>
<li>מוסיפים תוכניות ומארזים, ומשנים סכום אם צריך.</li>
<li>לוחצים <b class="ui">יצירת הצעת המחיר</b>. נפתח מסך המסמך.</li>
<li>בודקים נמענים, לוחצים <b class="ui">תצוגה מקדימה</b> ואז <b class="ui">שליחה ללקוחה</b>.</li>
</ol>
<figure class="tall"><div class="frame"><div class="shot" data-s="doc-quote" style="aspect-ratio:1360/1482" tabindex="0" role="button" aria-label="טיוטת הצעת מחיר לפני שליחה, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>טיוטת הצעת מחיר לפני שליחה</figcaption></figure>
<div class="note tip"><strong>מה קורה כשהיא מאשרת</strong>הליד הופך ללקוחה, נפתחת עסקה לפי ההצעה, וטופס ההזמנה והחוזה נשלחים במייל אחד. אין צורך ללחוץ על כלום.</div>
<h3>תרחישים</h3>
<details class="scn" id="s27"><summary>התקשרתי ולא ענו</summary><div class="scn-body">
<p>לוחצים <b class="ui">+ Follow Up חדש</b>, כותבים "לא ענתה" וקובעים מועד. הליד יופיע במסך העבודה ביום הזה.</p>
</div></details>
<details class="scn" id="s28"><summary>קבעתי מועד חזרה וכבר דיברתי איתה</summary><div class="scn-body">
<p>מתעדים Follow Up חדש. אם אין צורך בשיחה נוספת, משאירים את המועד הבא ריק, והפריט יורד מרשימת הטיפול.</p>
</div></details>
<details class="scn" id="s29"><summary>טעיתי בתיעוד</summary><div class="scn-body">
<p>לכל שורה יש <b class="ui">עריכה</b> ו<b class="ui">מחיקה</b>.</p>
</div></details>
<details class="scn" id="s30"><summary>מחקתי איש קשר, תיעוד או תזכורת בטעות</summary><div class="scn-body">
<p>בתחתית הכרטיס יש <b class="ui">פריטים שהוסרו לאחרונה</b>. לוחצים <b class="ui">שחזור</b>. אפשר לשחזר עד 30 יום.</p>
<figure class="small"><div class="frame"><div class="shot" data-s="lead-restore" style="aspect-ratio:524/192" tabindex="0" role="button" aria-label="שחזור פריט שהוסר, הגדלה"></div></div><figcaption>שחזור פריט שהוסר</figcaption></figure>
</div></details>
<details class="scn" id="s31"><summary>היא ביקשה שינוי בהצעה שכבר נשלחה</summary><div class="scn-body">
<p>יוצרים הצעה חדשה ושולחים אותה. מודיעים לה לאשר רק את החדשה, כי הקישור להצעה הקודמת עדיין קיים.</p>
</div></details>
<details class="scn" id="s32"><summary>היא אישרה בטלפון ולא בטופס המקוון</summary><div class="scn-body">
<p>לוחצים <b class="ui">המרה ללקוחה</b> ופותחים את העסקה ידנית בכרטיס הלקוחה. בהמרה ידנית העסקה והמסמכים לא נוצרים לבד.</p>
</div></details>
<details class="scn" id="s33"><summary>הופיע "יש להשלים פרטי בית ספר"</summary><div class="scn-body">
<p>לוחצים <b class="ui">עריכה</b> בכרטיס <b class="ui">פרטי בית ספר</b>, ממלאים שם ושומרים.</p>
</div></details>
<details class="scn" id="s34"><summary>ההצעה לא נשלחת כי אין נמענים</summary><div class="scn-body">
<p>אין איש קשר עם דוא"ל. מוסיפים כתובת לאיש הקשר, או מוסיפים נמען לשליחה הזו בלבד.</p>
</div></details>
<details class="scn" id="s35"><summary>הליד נעול ולא ניתן לשינוי</summary><div class="scn-body">
<p>הוא כבר הומר ללקוחה. ממשיכים בכרטיס הלקוחה.</p>
</div></details>
<details class="scn" id="s36"><summary>ליד של לקוחה קיימת</summary><div class="scn-body">
<figure class="tall"><div class="frame"><div class="shot" data-s="lead-returning" style="aspect-ratio:1360/1834" tabindex="0" role="button" aria-label="ליד לרכישה חדשה של לקוחה קיימת, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>ליד לרכישה חדשה של לקוחה קיימת</figcaption></figure>
<p>הנתונים שנרשמים כאן לא משנים את כרטיס הלקוחה עד שהצעת המחיר מאושרת או עד שלוחצים <b class="ui">צירוף לכרטיס הלקוחה</b>. אם נוספו פרטים חדשים, למשל רכזת חדשה, המסמכים ימתינו לאישור שלכם בעסקה.</p>
</div></details>
</section>
<section class="chapter" id="customers"><h2><span class="num">7</span>לקוחות: רשימה והוספה</h2>
<p class="lead-text">כל בתי הספר שרכשו, או שנרשמו ישירות כלקוחות.</p>
<figure><div class="frame"><div class="shot" data-s="customers" style="aspect-ratio:1360/885" tabindex="0" role="button" aria-label="רשימת הלקוחות, הגדלה"></div></div><figcaption>רשימת הלקוחות</figcaption></figure>
<ul>
<li>כוכב זהב: מנויה פעילה. כוכב אפור: מנויה לשעבר.</li>
<li>אפשר לסנן לפי עיר, תוכנית שנרכשה, מצב מנוי וסטטוס.</li>
</ul>
<h3>שלוש דרכים להוסיף לקוחה</h3>
<ul>
<li>אישור הצעת מחיר על ידי הליד. זה קורה אוטומטית.</li>
<li><b class="ui">המרה ללקוחה</b> בכרטיס הליד.</li>
<li><b class="ui">+ לקוחה חדשה</b> ברשימת הלקוחות, למי שלא הייתה ליד.</li>
</ul>
<figure><div class="frame"><div class="shot" data-s="customer-new" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="פתיחת לקוחה ידנית, הגדלה"></div></div><figcaption>פתיחת לקוחה ידנית</figcaption></figure>
<p>שם המוסד ואיש קשר אחד הם חובה. לאיש קשר ראשי חובה גם טלפון ודוא"ל. אם לא סומן ראשי, הראשון ברשימה יהיה הראשי.</p>
<h3>תרחישים</h3>
<details class="scn" id="s37"><summary>הופיע "בית ספר בשם זה כבר קיים במערכת"</summary><div class="scn-body">
<p>מחפשים אותו ב<b class="ui">חיפוש גלובלי</b>. אם הוא ליד, ממירים אותו ללקוחה. אם מדובר בבית ספר אחר עם אותו שם, מוסיפים את העיר לשם.</p>
</div></details>
<details class="scn" id="s38"><summary>הופיע "ח.פ. זה כבר קיים במערכת"</summary><div class="scn-body">
<p>המוסד כבר רשום, אולי בשם אחר. מחפשים אותו לפי שם דומה, טלפון או איש קשר.</p>
</div></details>
<details class="scn" id="s39"><summary>נפתח חלון התאמה ל-Smove</summary><div class="scn-body">
<p>כתובת הדוא"ל כבר קיימת ברשימת הדיוור. בודקים שזה אותו אדם. אם כן, לוחצים <b class="ui">אישור התאמה ופתיחת הלקוחה</b>. אם לא, <b class="ui">חזרה לעריכה</b>.</p>
</div></details>
<details class="scn" id="s40"><summary>Smove לא זמין כשמוסיפים לקוחה או איש קשר</summary><div class="scn-body">
<p>ממשיכים כרגיל, והפרטים נשמרים. ההצטרפות לרשימת הדיוור ממתינה, והמערכת מנסה לשלוח אותה שוב כל 10 דקות עד ש-Smove חוזר לפעול. גם הסרה מהרשימה נשמרת ונשלחת כך.</p>
</div></details>
<details class="scn" id="s41"><summary>איך מוחקים לקוחה</summary><div class="scn-body">
<p>אין מחיקה, כדי לשמור על מסמכים וכספים. משנים את הסטטוס בראש הכרטיס.</p>
</div></details>
<details class="scn" id="s42"><summary>יש לי הרבה לקוחות להוסיף</summary><div class="scn-body">
<p>משתמשים ב<b class="ui">יבוא נתונים</b> בהגדרות. ראו בפרק על היבוא.</p>
</div></details>
</section>
<section class="chapter" id="customer"><h2><span class="num">8</span>כרטיס לקוחה</h2>
<p class="lead-text">שש לשוניות: פרטים, מנוי, עסקאות, תשלומים, חומרים והיסטוריה.</p>
<figure><div class="frame"><div class="shot" data-s="cust" style="aspect-ratio:1360/1127" tabindex="0" role="button" aria-label="לשונית בית ספר ואנשי קשר, הגדלה"></div></div><figcaption>לשונית בית ספר ואנשי קשר</figcaption></figure>
<h3>התגיות בראש הכרטיס</h3>
<div class="table-wrap"><table><thead><tr><th>תגית</th><th>משמעות</th></tr></thead><tbody>
<tr><td>מנויה פעילה</td><td>יש לה מנוי שוטף.</td></tr>
<tr><td>מנויה לשעבר — זכאית לאחוז הנחה</td><td>היה לה מנוי והסתיים. ההנחה לא ניתנת לבד: רושמים אותה בעסקה.</td></tr>
<tr><td>חוב פתוח</td><td>יתרה שלא מכוסה בצ'קים.</td></tr>
<tr><td>התראת חריגת מחיר</td><td>סך התוכניות הבודדות שרכשה עבר את מחיר המנוי השנתי. הזדמנות להציע מנוי.</td></tr>
</tbody></table></div>
<h3>פרטים נוספים שמשפיעים על המערכת</h3>
<ul>
<li><strong>מספר כיתות בשנתון</strong> קובע את המחיר בעסקה חדשה.</li>
<li><strong>בעלות בית ספר</strong> משמשת לסינון בדיוור.</li>
<li><strong>שם לחשבונית וח.פ.</strong> מופיעים בחשבונית.</li>
</ul>
<figure><div class="frame"><div class="shot" data-s="cust-edit" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="עריכת פרטי בית הספר, הגדלה"></div></div><figcaption>עריכת פרטי בית הספר</figcaption></figure>
<h3>אנשי קשר</h3>
<figure><div class="frame"><div class="shot" data-s="cust-contact" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="הוספת איש קשר, הגדלה"></div></div><figcaption>הוספת איש קשר</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>סימון</th><th>מה מקבלים</th></tr></thead><tbody>
<tr><td>ראשי</td><td>הצעות מחיר, טפסים, חוזים, חומרים ודיוור.</td></tr>
<tr><td>חשבונאי בלבד</td><td>חשבוניות, קבלות וקישורי תשלום. לא מקבלים דיוור.</td></tr>
<tr><td>ראשי וגם חשבונאי</td><td>הכול.</td></tr>
<tr><td>ללא סימון</td><td>לא נבחרים אוטומטית למסמכים.</td></tr>
</tbody></table></div>
<p>תגית <b class="ui">Smove</b> אומרת שאיש הקשר נמצא ברשימת הדיוור, ותגית <b class="ui">ממתין ל־Smove</b> שהוא יתווסף אליה לבד. בעריכת איש קשר אפשר גם לקבוע לאילו עסקאות הוא שייך.</p>
<h3>תזכורות</h3>
<figure><div class="frame"><div class="shot" data-s="cust-reminder" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="תזכורת עם תאריך ומשתמשת אחראית, הגדלה"></div></div><figcaption>תזכורת עם תאריך ומשתמשת אחראית</figcaption></figure>
<h3>מסמכים ותשלומים</h3>
<figure><div class="frame"><div class="shot" data-s="cust-billing" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="סיכום תשלומים לכל העסקאות, הגדלה"></div></div><figcaption>סיכום תשלומים לכל העסקאות</figcaption></figure>
<h3>היסטוריית פעילות</h3>
<figure class="tall"><div class="frame"><div class="shot" data-s="cust-activity" style="aspect-ratio:1360/3500" tabindex="0" role="button" aria-label="כל מה שקרה עם הלקוחה, כולל שלב הליד, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>כל מה שקרה עם הלקוחה, כולל שלב הליד</figcaption></figure>
<h3>תרחישים</h3>
<details class="scn" id="s43"><summary>איש הקשר הראשי התחלף</summary><div class="scn-body">
<ol class="steps">
<li>מוסיפים את איש הקשר החדש ומסמנים אותו כראשי.</li>
<li>עורכים את הקודם ומסירים ממנו את הסימון, או מסירים אותו לגמרי.</li>
</ol>
<p>הסדר חשוב. בלי ראשי אחר תופיע ההודעה "לכל לקוחה חייב להיות לפחות איש קשר ראשי אחד".</p>
</div></details>
<details class="scn" id="s44"><summary>אותו אדם אחראי על כמה בתי ספר</summary><div class="scn-body">
<p>בשינוי שם, טלפון או דוא"ל נפתח חלון עם שלוש אפשרויות:</p>
<ul>
<li><b class="ui">שמירה אצל כולן</b>: אותו אדם, והפרטים השתנו.</li>
<li><b class="ui">הוספה כאיש קשר חדש</b>: זה אדם אחר, והקודם נשאר אצל האחרות.</li>
<li><b class="ui">חזרה לעריכה</b>: לא נשמר דבר.</li>
</ul>
<p>התפקיד והסימונים "ראשי" ו"חשבונאי" נשמרים לכל לקוחה בנפרד.</p>
</div></details>
<details class="scn" id="s45"><summary>איש קשר שמטפל רק בעסקה אחת</summary><div class="scn-body">
<p>בעריכת איש הקשר מסמנים את העסקאות שלו. בכרטיס תופיע תגית, למשל "1 מתוך 3 עסקאות", והוא יקבל מסמכים רק עליהן.</p>
</div></details>
<details class="scn" id="s46"><summary>הופיע "יש להשלים את שם איש הקשר הראשי"</summary><div class="scn-body">
<p>הליד הומר עם טלפון ודוא"ל בלי שם. לוחצים <b class="ui">עריכה</b> ומוסיפים שם.</p>
</div></details>
<details class="scn" id="s47"><summary>הלקוחה מתעניינת ברכישה נוספת</summary><div class="scn-body">
<p>אם כבר סוכם, פותחים <b class="ui">+ עסקה חדשה</b>. אם צריך מעקב והצעת מחיר, פותחים ליד בשם בית הספר ובוחרים <b class="ui">כן, לפתוח ליד למעקב</b>.</p>
</div></details>
<details class="scn" id="s48"><summary>ללקוחה כתוב "אין חוב פתוח", אבל היא עוד לא שילמה הכול</summary><div class="scn-body">
<p>היתרה מכוסה בצ'קים שהתקבלו ועוד לא נפרעו.</p>
</div></details>
</section>
<section class="chapter" id="deals"><h2><span class="num">9</span>עסקאות</h2>
<p class="lead-text">עסקה מרכזת את מה שנמכר, המסמכים, הקבצים והתשלומים.</p>
<h3>פתיחת עסקה</h3>
<figure><div class="frame"><div class="shot" data-s="cust-deals" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="לשונית עסקאות בכרטיס הלקוחה, הגדלה"></div></div><figcaption>לשונית עסקאות בכרטיס הלקוחה</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="deal-new" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חלון עסקה חדשה, הגדלה"></div></div><figcaption>חלון עסקה חדשה</figcaption></figure>
<ol class="steps">
<li>בכרטיס הלקוחה, בלשונית <b class="ui">עסקאות</b>, לוחצים <b class="ui">+ עסקה חדשה</b>.</li>
<li>בודקים את מספר הכיתות. הוא קובע את המחיר.</li>
<li>מוסיפים תוכניות ומארזים. אפשר לשנות את הסכום של כל שורה.</li>
<li>ממלאים לפי הצורך הנחה, מע"מ, אמצעי תשלום, מטרת הזמנה והערות.</li>
<li>לוחצים <b class="ui">יצירת עסקה</b>.</li>
</ol>
<h3>איך מחושב המחיר</h3>
<div class="table-wrap"><table><thead><tr><th>מה</th><th>איך</th></tr></thead><tbody>
<tr><td>מחיר בסיס</td><td>לפי המחירון ומדרגת הכיתות: 1–2, 3–4 או 5–6. מעל 6 כיתות נחשב 5–6.</td></tr>
<tr><td>פרימיום למנויה פעילה</td><td>10% הנחה אוטומטית על התוכנית.</td></tr>
<tr><td>אחוז הנחה</td><td>יורד מסך העסקה.</td></tr>
<tr><td>כולל מע"מ</td><td>מוסיף 18%. החשבונית תצא מעוסק מורשה או מחברה.</td></tr>
<tr><td>מחיר לפי מספר תלמידות</td><td>מחיר לתלמידה כפול מספר התלמידות.</td></tr>
</tbody></table></div>
<figure class="small"><div class="frame"><div class="shot" data-s="deal-itemscard" style="aspect-ratio:524/291" tabindex="0" role="button" aria-label="עסקה עם מארז, תוכנית והנחה של 10%, הגדלה"></div></div><figcaption>עסקה עם מארז, תוכנית והנחה של 10%</figcaption></figure>
<h3>כרטיס העסקה</h3>
<figure class="tall"><div class="frame"><div class="shot" data-s="deal" style="aspect-ratio:1360/3097" tabindex="0" role="button" aria-label="כרטיס עסקה מלא, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>כרטיס עסקה מלא</figcaption></figure>
<h3>תאריך צפי תשלום</h3>
<p>משימת הגבייה מופיעה במסך העבודה רק מהתאריך הזה. ברירת המחדל היא יום פתיחת העסקה. לשינוי בוחרים תאריך בשדה <b class="ui">תאריך צפי תשלום</b> ולוחצים <b class="ui">שמירת פרטי עסקה</b>.</p>
<h3>סטטוסים</h3>
<p>הסטטוס מוצג לקריאה בלבד ומשתנה לבד לפי החשבונית והתשלומים. התאריך שלידו הוא היום שבו השתנה לאחרונה.</p>
<div class="table-wrap"><table><thead><tr><th>סטטוס</th><th>איך מגיעים אליו</th></tr></thead><tbody>
<tr><td>פתוחה</td><td>מצב ההתחלה.</td></tr>
<tr><td>נשלחה חשבונית</td><td>אוטומטית, כשהחשבונית נשלחה.</td></tr>
<tr><td>שולמה</td><td>אוטומטית, כשהתשלומים מכסים את הסכום.</td></tr>
<tr><td>מבוטלת</td><td>בלחיצה על <b class="ui">ביטול העסקה</b>. אי אפשר לחזור ממנה.</td></tr>
</tbody></table></div>
<h3>תיקיית קבצים</h3>
<figure><div class="frame"><div class="shot" data-s="deal-files" style="aspect-ratio:1044/268" tabindex="0" role="button" aria-label="קבצים שנשמרו לעסקה, הגדלה"></div></div><figcaption>קבצים שנשמרו לעסקה</figcaption></figure>
<p>אפשר לשמור <bdi>PDF</bdi> ותמונות, עד 10MB לקובץ ועד 20 קבצים בהעלאה. הקבצים לשימוש פנימי ולא נשלחים ללקוחה.</p>
<h3>תרחישים</h3>
<details class="scn" id="s49"><summary>טעיתי בתוכנית או בסכום</summary><div class="scn-body">
<figure><div class="frame"><div class="shot" data-s="deal-items" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="עריכת התוכניות בעסקה, הגדלה"></div></div><figcaption>עריכת התוכניות בעסקה</figcaption></figure>
<p>כל עוד לא נשלח מסמך, לוחצים <b class="ui">עריכה</b> בכרטיס <b class="ui">תוכניות ומארזים בעסקה</b> ומתקנים. בעסקה עם כמה שורות משנים את הסכום רק שם, ולא בשדה <b class="ui">סכום מוסכם</b>.</p>
</div></details>
<details class="scn" id="s50"><summary>כפתור העריכה אפור</summary><div class="scn-body">
<div class="table-wrap"><table><thead><tr><th>מצב</th><th>מה עושים</th></tr></thead><tbody>
<tr><td>נשלח מסמך ללקוחה, עוד אין חשבונית</td><td>מבטלים את העסקה ופותחים חדשה עם הפרטים הנכונים.</td></tr>
<tr><td>כבר הופקה חשבונית</td><td>מפיקים חשבונית זיכוי, ופותחים עסקה חדשה אם צריך.</td></tr>
<tr><td>העסקה מבוטלת</td><td>פותחים עסקה חדשה.</td></tr>
</tbody></table></div>
</div></details>
<details class="scn" id="s51"><summary>הופיע "הלקוחה כבר רכשה בעבר"</summary><div class="scn-body">
<p>זו שאלה, לא חסימה. מאשרים אם הרכישה החוזרת מכוונת.</p>
</div></details>
<details class="scn" id="s52"><summary>הופיע "למחיר של פריט בעסקה יש לבחור מספר כיתות"</summary><div class="scn-body">
<p>בכרטיס הלקוחה חסר מספר כיתות בשנתון. בוחרים בחלון העסקה, וכדאי להשלים גם בכרטיס.</p>
</div></details>
<details class="scn" id="s53"><summary>לא מוצאים תוכנית ברשימה</summary><div class="scn-body">
<p>היא מושבתת. מפעילים אותה ב<b class="ui">קטלוג תוכניות</b>.</p>
</div></details>
<details class="scn" id="s54"><summary>אי אפשר למכור מנוי</summary><div class="scn-body">
<div class="table-wrap"><table><thead><tr><th>הודעה</th><th>סיבה</th></tr></thead><tbody>
<tr><td>שנת הלימודים של המארז כבר הסתיימה</td><td>בוחרים את המנוי של השנה הנוכחית, או יוצרים אותו בקטלוג.</td></tr>
<tr><td>ללקוחה כבר יש מנוי פעיל במארז</td><td>אותו מנוי נמכר פעם אחת בלבד.</td></tr>
<tr><td>עסקה יכולה לכלול מארז מנוי אחד בלבד</td><td>פותחים עסקה נפרדת.</td></tr>
<tr><td>לא ניתן להוסיף או להסיר מארז מנוי בעסקה קיימת</td><td>פותחים עסקה חדשה, או מבטלים את המנוי.</td></tr>
</tbody></table></div>
</div></details>
<details class="scn" id="s55"><summary>לקוחה רוצה לבטל עסקה</summary><div class="scn-body">
<ol class="steps">
<li>בודקים בתשלומים אם יש צ'קים, קישור פתוח או הוראת קבע, ומבטלים אותם.</li>
<li>אם הופקה חשבונית, מפיקים חשבונית זיכוי.</li>
<li>לוחצים <b class="ui">ביטול העסקה</b> ומאשרים.</li>
</ol>
<p>עסקת מנוי מבטלים רק מלשונית <b class="ui">מנוי</b>.</p>
<div class="note warn"><strong>ביטול עסקה אינו הפיך</strong>אי אפשר לפתוח מחדש עסקה שבוטלה. אם בוטלה בטעות, פותחים עסקה חדשה.</div>
</div></details>
<details class="scn" id="s56"><summary>הופיע "העסקה עודכנה על ידי משתמשת אחרת בינתיים"</summary><div class="scn-body">
<p>שתי משתמשות עבדו על אותה עסקה. מרעננים את הדף, בודקים מה השתנה ומבצעים שוב.</p>
</div></details>
<details class="scn" id="s57"><summary>המערכת לא נותנת לסמן "שולמה"</summary><div class="scn-body">
<p>הסטטוס מתעדכן לבד. רושמים את התשלום שחסר.</p>
</div></details>
<details class="scn" id="s58"><summary>עסקה ישנה שלא רוצים לקבל עליה תזכורות</summary><div class="scn-body">
<p>מסמנים <b class="ui">עסקת עבר — לא דורשת טיפול</b> ושומרים.</p>
</div></details>
<details class="scn" id="s59"><summary>הופיע "טופס ההזמנה והחוזה ממתינים לאישור"</summary><div class="scn-body">
<figure><div class="frame"><div class="shot" data-s="deal-approval" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="נתונים חדשים מהליד מחכים לבדיקה, הגדלה"></div></div><figcaption>נתונים חדשים מהליד מחכים לבדיקה</figcaption></figure>
<p>לקוחה קיימת אישרה הצעה, ובליד היו פרטים שלא היו בכרטיס. בודקים אותם ב<b class="ui">בדיקה בכרטיס הלקוחה</b>, מתקנים אם צריך, ולוחצים <b class="ui">אישור הנתונים ושליחת טופס הזמנה וחוזה</b>.</p>
</div></details>
</section>
<section class="chapter" id="documents"><h2><span class="num">10</span>מסמכים וחתימות</h2>
<p class="lead-text">הסדר: הצעת מחיר (לא חובה), טופס הזמנה וחוזה יחד, חשבונית, ולפי הצורך זיכוי.</p>
<figure><div class="frame"><div class="shot" data-s="deal-docs" style="aspect-ratio:1044/462" tabindex="0" role="button" aria-label="המסמכים בעסקה. ירוק: המסמך קיים, הגדלה"></div></div><figcaption>המסמכים בעסקה. ירוק: המסמך קיים</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>מסמך</th><th>מה צריך לפני</th><th>דרך מה נשלח</th></tr></thead><tbody>
<tr><td>הצעת מחיר</td><td>לא צריך דבר</td><td>מייל עם טופס מקוון ו-PDF</td></tr>
<tr><td>טופס הזמנה וחוזה</td><td>לא צריך דבר</td><td>מייל אחד לשניהם</td></tr>
<tr><td>חשבונית</td><td>חוזה שהופק</td><td>SUMIT שולח לגורם החשבונאי</td></tr>
<tr><td>חשבונית זיכוי</td><td>חשבונית שהופקה</td><td>SUMIT שולח לגורם החשבונאי</td></tr>
</tbody></table></div>
<h3>שליחת טופס הזמנה וחוזה</h3>
<figure><div class="frame"><div class="shot" data-s="deal-orderform" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="מסך טופס ההזמנה אחרי ההפקה, הגדלה"></div></div><figcaption>מסך טופס ההזמנה אחרי ההפקה</figcaption></figure>
<ol class="steps">
<li>בעסקה לוחצים <b class="ui">+ הפקת טופס הזמנה וחוזה</b>. אם יש כמה תבניות, בוחרים.</li>
<li>נפתח מסך טופס ההזמנה. בודקים את התוכן ואת השדות.</li>
<li>שדה עם תגית <b class="ui">מקושר</b> התמלא מכרטיס הלקוחה או מהעסקה. כוכבית: שדה חובה.</li>
<li>בודקים נמענים, ואפשר להוסיף נמען לשליחה זו בלבד.</li>
<li>לוחצים <b class="ui">תצוגה מקדימה</b>, ואז <b class="ui">שליחת טופס ההזמנה והחוזה</b>.</li>
</ol>
<figure><div class="frame"><div class="shot" data-s="email-preview" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="תצוגה מקדימה. אפשר לשלוח מייל בדיקה לעצמכם, הגדלה"></div></div><figcaption>תצוגה מקדימה. אפשר לשלוח מייל בדיקה לעצמכם</figcaption></figure>
<h3>מה הלקוחה רואה</h3>
<figure><div class="frame"><div class="shot" data-s="sign" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="דף האישור של הלקוחה, בלי צורך בסיסמה, הגדלה"></div></div><figcaption>דף האישור של הלקוחה, בלי צורך בסיסמה</figcaption></figure>
<p>הלקוחה ממלאת פרטים חסרים ולוחצת <b class="ui">אישור וחתימה</b>. במערכת מתעדכנים מיד מועד הפתיחה ומועד האישור.</p>
<figure class="tall"><div class="frame"><div class="shot" data-s="doc-order" style="aspect-ratio:1360/1345" tabindex="0" role="button" aria-label="מעקב אחרי מסמך שנשלח: כרטיס &quot;סטטוס תהליך&quot;, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>מעקב אחרי מסמך שנשלח: כרטיס "סטטוס תהליך"</figcaption></figure>
<h3>הפקת חשבונית</h3>
<ol class="steps">
<li>בעסקה בוחרים עוסק.</li>
<li>לוחצים <b class="ui">הפקת חשבונית</b>. נוצרת טיוטה.</li>
<li>בודקים את השורות והסכום. אפשר להוסיף שורה.</li>
<li>לוחצים <b class="ui">הפקה מול Summit</b>. החשבונית יוצאת ונשלחת.</li>
</ol>
<figure><div class="frame"><div class="shot" data-s="doc-invoice" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חשבונית שהופקה, הגדלה"></div></div><figcaption>חשבונית שהופקה</figcaption></figure>
<div class="note warn"><strong>חשבונית היא סופית</strong>אחרי ההפקה אי אפשר לשנות את סכום העסקה או את העוסק. בודקים שם לחשבונית, ח.פ., סכום ומע"מ לפני הלחיצה.</div>
<div class="note info"><strong>עוסק פטור</strong>במקום חשבונית מס מופק חשבון עסקה, ובמקום חשבונית זיכוי מופקת קבלת זיכוי.</div>
<h3>תרחישים: שליחה וחתימה</h3>
<details class="scn" id="s60"><summary>הלקוחה אומרת שלא קיבלה את המייל</summary><div class="scn-body">
<ol class="steps">
<li>במסך המסמך בודקים לאיזו כתובת נשלח ומתי.</li>
<li>מבקשים ממנה לבדוק בספאם ובקידומי מכירות.</li>
<li>בודקים בפעמון וב<b class="ui">יומן פעילות</b> שלא הייתה תקלה בשליחה.</li>
<li>אם הכתובת שגויה, מתקנים אותה בכרטיס הלקוחה. אפשר להוריד <bdi>PDF</bdi> ב<b class="ui">תצוגת הדפסה / <bdi>PDF</bdi></b> ולשלוח בעצמכם.</li>
</ol>
</div></details>
<details class="scn" id="s61"><summary>היא חתמה על נייר ושלחה סריקה</summary><div class="scn-body">
<p>בעסקה לוחצים <b class="ui">סמן כנחתם</b> ליד המסמך. אפשר גם במסך המסמך: <b class="ui">סימון כטופס שהתקבל</b> או <b class="ui">סימון כחוזה שנחתם</b>. את הסריקה שומרים ב<b class="ui">תיקיית קבצים</b>.</p>
</div></details>
<details class="scn" id="s62"><summary>היא פתחה את המסמך ולא אישרה</summary><div class="scn-body">
<p>ב<b class="ui">סטטוס תהליך</b> מופיע "נפתח ע"י הלקוחה" בלי אישור. מתקשרים. לפעמים חסר שדה חובה שהיא לא יודעת למלא.</p>
</div></details>
<details class="scn" id="s63"><summary>צריך לתקן פרט במסמך שכבר אושר</summary><div class="scn-body">
<p>השדות ננעלים אחרי אישור. מתקנים את הפרט בכרטיס הלקוחה. אם נוסח החוזה עצמו שגוי, פותחים עסקה חדשה ומבטלים את הקודמת.</p>
</div></details>
<details class="scn" id="s64"><summary>הפקתי טיוטה בטעות</summary><div class="scn-body">
<p>כל עוד לא נשלחה, לוחצים <b class="ui">מחיקה</b> ליד הטיוטה בעסקה.</p>
</div></details>
<details class="scn" id="s65"><summary>המסמך נעשה מחוץ למערכת</summary><div class="scn-body">
<figure><div class="frame"><div class="shot" data-s="deal-external" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="רישום מסמך שנעשה מחוץ למערכת, הגדלה"></div></div><figcaption>רישום מסמך שנעשה מחוץ למערכת</figcaption></figure>
<p>לוחצים <b class="ui">+ רישום מסמך שנעשה מחוץ למערכת</b>, בוחרים סוג, מצב ותאריך. שום דבר לא נשלח. אפשר למחוק את הרישום כל עוד לא נשענים עליו מסמך או קבלה.</p>
</div></details>
<details class="scn" id="s66"><summary>הופיע "לא נמצאה תבנית פעילה"</summary><div class="scn-body">
<p>התבנית מושבתת. מפעילים אותה בהגדרות, בלשונית <b class="ui">תבניות מסמכים</b>.</p>
</div></details>
<details class="scn" id="s67"><summary>לא הצלחתי לשלוח את החוזה לבד</summary><div class="scn-body">
<p>החוזה וטופס ההזמנה נשלחים יחד. שולחים ממסך טופס ההזמנה.</p>
</div></details>
<h3>תרחישים: חשבונית וזיכוי</h3>
<details class="scn" id="s68"><summary>כפתור "הפקת חשבונית" אפור</summary><div class="scn-body">
<div class="table-wrap"><table><thead><tr><th>סיבה</th><th>פתרון</th></tr></thead><tbody>
<tr><td>עוד לא הופק חוזה</td><td>מפיקים טופס הזמנה וחוזה, או רושמים חוזה חיצוני.</td></tr>
<tr><td>כבר יש חשבונית</td><td>לכל עסקה חשבונית אחת.</td></tr>
<tr><td>לא נבחר עוסק</td><td>בוחרים ברשימה.</td></tr>
</tbody></table></div>
</div></details>
<details class="scn" id="s69"><summary>העוסק "נעול לעסקה"</summary><div class="scn-body">
<p>כבר הופק מסמך מהעוסק הזה, וכל מסמכי העסקה חייבים לצאת ממנו.</p>
</div></details>
<details class="scn" id="s70"><summary>העוסק הנכון לא מתאים לסימון המע"מ</summary><div class="scn-body">
<p>עסקה שכוללת מע"מ יוצאת מעוסק מורשה או מחברה. עסקה בלי מע"מ יוצאת מעוסק פטור. מתקנים את הסימון <b class="ui">כולל מע"מ</b> בפרטי העסקה.</p>
</div></details>
<details class="scn" id="s71"><summary>הופיע "ההפקה מול SUMIT נכשלה"</summary><div class="scn-body">
<p>שום דבר לא נשלח ללקוחה. קוראים את פירוט השגיאה, מתקנים ומנסים שוב. אם השגיאה חוזרת, בודקים את החיבור בהגדרות עם <b class="ui">בדיקת חיבור</b>.</p>
</div></details>
<details class="scn" id="s72"><summary>הופיע "SUMIT במצב בדיקה"</summary><div class="scn-body">
<p>נוצרה טיוטה בלבד. מכבים את <b class="ui">מצב בדיקה</b> בהגדרות, בלשונית <b class="ui">אינטגרציות</b>, ולוחצים <b class="ui">הפקה שוב מול Summit</b>.</p>
</div></details>
<details class="scn" id="s73"><summary>סה"כ החשבונית שונה מסכום העסקה</summary><div class="scn-body">
<p>הוספתם או הסרתם שורה. חוזרים לעסקה ומעדכנים את הסכום לפני ההפקה. אחר כך כבר אי אפשר.</p>
</div></details>
<details class="scn" id="s74"><summary>צריך להפיק זיכוי</summary><div class="scn-body">
<figure><div class="frame"><div class="shot" data-s="deal-credit" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חשבונית זיכוי בעסקה רגילה, הגדלה"></div></div><figcaption>חשבונית זיכוי בעסקה רגילה</figcaption></figure>
<ol class="steps">
<li>בעסקה לוחצים <b class="ui">+ הפקת חשבונית זיכוי</b>.</li>
<li>רושמים פירוט וסכום, מלא או חלקי.</li>
<li>מאשרים. הזיכוי מופק ונשלח ללקוחה מיד.</li>
</ol>
<p>לכל עסקה זיכוי אחד. במנוי מפיקים אותו מלשונית <b class="ui">מנוי</b>.</p>
<div class="note info"><strong>הזיכוי לא מחזיר כסף</strong>חשבונית זיכוי היא מסמך. את ההחזר עצמו מבצעים בבנק או ב-SUMIT.</div>
</div></details>
<details class="scn" id="s75"><summary>עוסק פטור: "אין מה לזכות"</summary><div class="scn-body">
<p>הופק רק חשבון עסקה ולא התקבל כסף. מספיק לבטל את העסקה. אם התקבל כסף, הזיכוי מוגבל לסכום ששולם.</p>
</div></details>
<details class="scn" id="s76"><summary>"ללקוחה אין גורם חשבונאי או איש קשר ראשי עם דוא"ל"</summary><div class="scn-body">
<p>מוסיפים דוא"ל לאיש קשר ראשי או חשבונאי ומנסים שוב.</p>
</div></details>
</section>
<section class="chapter" id="payments"><h2><span class="num">11</span>תשלומים וקבלות</h2>
<p class="lead-text">בוחרים איך משלמים, והמערכת מציגה את השלב הבא.</p>
<div class="table-wrap"><table><thead><tr><th>אמצעי</th><th>מה עושים</th><th>מתי יוצאת קבלה</th></tr></thead><tbody>
<tr><td>אשראי</td><td>שולחים קישור</td><td>אוטומטית אחרי התשלום</td></tr>
<tr><td>הוראת קבע</td><td>שולחים קישור לחודש הראשון</td><td>אוטומטית בכל חיוב</td></tr>
<tr><td>העברה בנקאית</td><td>רושמים שהתקבל</td><td>מיד עם הרישום</td></tr>
<tr><td>צ'קים</td><td>רושמים את כולם מראש</td><td>כשכל צ'ק נפרע</td></tr>
</tbody></table></div>
<h3>אשראי</h3>
<figure><div class="frame"><div class="shot" data-s="pay-card" style="aspect-ratio:1044/827" tabindex="0" role="button" aria-label="שליחת קישור לתשלום, הגדלה"></div></div><figcaption>שליחת קישור לתשלום</figcaption></figure>
<ol class="steps">
<li>בוחרים <b class="ui">אשראי</b>. הסכום והדוא"ל כבר מלאים ואפשר לשנות אותם.</li>
<li>לוחצים <b class="ui">שליחת קישור לתשלום</b>.</li>
<li>עוקבים בטבלה <b class="ui">קישורים שנשלחו</b>.</li>
</ol>
<figure><div class="frame"><div class="shot" data-s="deal-pay-link" style="aspect-ratio:1044/971" tabindex="0" role="button" aria-label="קישור שממתין לתשלום, הגדלה"></div></div><figcaption>קישור שממתין לתשלום</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>סטטוס קישור</th><th>משמעות</th></tr></thead><tbody>
<tr><td>ממתין לתשלום</td><td>אפשר <b class="ui">העתקת קישור</b> ל-WhatsApp, או <b class="ui">שליחה חוזרת</b>.</td></tr>
<tr><td>שולם</td><td>התשלום נרשם והקבלה נשלחה.</td></tr>
<tr><td>פג תוקף</td><td>עברו 10 ימים. שולחים קישור חדש.</td></tr>
<tr><td>בוטל</td><td>הקישור לא בשימוש.</td></tr>
</tbody></table></div>
<p>אם הכרטיס כבר שמור ב-SUMIT, אפשר לפתוח <b class="ui">הכרטיס כבר שמור ב-SUMIT? חיוב ישיר</b> ולחייב מיד.</p>
<h3>הוראת קבע</h3>
<figure><div class="frame"><div class="shot" data-s="pay-standing" style="aspect-ratio:1044/827" tabindex="0" role="button" aria-label="הקמת הוראת קבע, הגדלה"></div></div><figcaption>הקמת הוראת קבע</figcaption></figure>
<p>הלקוחה משלמת את החודש הראשון בקישור, הכרטיס נשמר, ומהחודש הבא החיוב אוטומטי. כל חיוב נרשם בעסקה.</p>
<figure><div class="frame"><div class="shot" data-s="deal-pay-sub" style="aspect-ratio:1044/944" tabindex="0" role="button" aria-label="מנוי עם ארבעה חיובים חודשיים שהתקבלו, הגדלה"></div></div><figcaption>מנוי עם ארבעה חיובים חודשיים שהתקבלו</figcaption></figure>
<h3>העברה בנקאית</h3>
<figure><div class="frame"><div class="shot" data-s="pay-bank" style="aspect-ratio:1044/775" tabindex="0" role="button" aria-label="רישום העברה והפקת קבלה, הגדלה"></div></div><figcaption>רישום העברה והפקת קבלה</figcaption></figure>
<p>רושמים רק אחרי שראיתם את הכסף בחשבון. הקבלה יוצאת ללקוחה מיד.</p>
<h3>צ'קים</h3>
<figure><div class="frame"><div class="shot" data-s="deal-pay-checks" style="aspect-ratio:1044/1037" tabindex="0" role="button" aria-label="סדרת צ&#x27;קים: אחד נפרע, אחד הגיע מועדו ואחד עתידי, הגדלה"></div></div><figcaption>סדרת צ'קים: אחד נפרע, אחד הגיע מועדו ואחד עתידי</figcaption></figure>
<ol class="steps">
<li>ממלאים את הצ'ק הראשון: מספר, תאריך וסכום.</li>
<li>לוחצים <b class="ui">+ צ'ק נוסף</b>. השורה החדשה ממשיכה לבד: המספר הבא, חודש אחרי, אותו סכום.</li>
<li>לוחצים על כפתור הרישום.</li>
<li>ביום הפירעון מופיע כרטיס במסך העבודה, ומשם מפיקים קבלה.</li>
</ol>
<h3>תשלום שנעשה מחוץ למערכת</h3>
<figure><div class="frame"><div class="shot" data-s="pay-external" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="רישום תשלום וקבלה חיצוניים, הגדלה"></div></div><figcaption>רישום תשלום וקבלה חיצוניים</figcaption></figure>
<p><b class="ui">+ רישום תשלום וקבלה שנעשו מחוץ למערכת</b> מיועד לכסף שכבר התקבל וכבר ניתנה עליו קבלה. לא נשלחת קבלה נוספת.</p>
<h3>תרחישים: תשלום</h3>
<details class="scn" id="s77"><summary>הלקוחה משלמת חלק מהסכום</summary><div class="scn-body">
<p>משנים את הסכום לפני השליחה או הרישום. היתרה מתעדכנת, והעסקה תסומן "שולמה" רק כשהכול ישולם.</p>
</div></details>
<details class="scn" id="s78"><summary>היא רוצה לשלם חצי באשראי וחצי בהעברה</summary><div class="scn-body">
<p>שולחים קישור על חצי, ורושמים את ההעברה כשהיא מגיעה. אפשר לשלב כל צירוף של אמצעי תשלום.</p>
</div></details>
<details class="scn" id="s79"><summary>אי אפשר לשלוח קישור לתשלום</summary><div class="scn-body">
<div class="table-wrap"><table><thead><tr><th>הודעה</th><th>פתרון</th></tr></thead><tbody>
<tr><td>יש להפיק חשבונית לעסקה</td><td>מפיקים חשבונית תחילה.</td></tr>
<tr><td>הסכום גבוה מיתרת החוב</td><td>מקטינים את הסכום.</td></tr>
<tr><td>לעסקה הופקה קבלה לפני תשלום</td><td>רושמים את התשלום ידנית, כדי שלא תצא קבלה כפולה.</td></tr>
</tbody></table></div>
</div></details>
<details class="scn" id="s80"><summary>היא שילמה באשראי, והמערכת עוד לא מראה</summary><div class="scn-body">
<p>לפעמים התשלום מתעדכן באיחור. המערכת בודקת מול SUMIT פעמיים ביום, ב-08:00 וב-20:00. לא רושמים ידנית לפני שבודקים ב-SUMIT.</p>
</div></details>
<details class="scn" id="s81"><summary>היא פתחה את דף התשלום ולא סיימה</summary><div class="scn-body">
<p>לא בוצע חיוב. אותו קישור עדיין עובד עד תאריך התוקף.</p>
</div></details>
<details class="scn" id="s82"><summary>המייל עם הקישור נכשל</summary><div class="scn-body">
<p>דף התשלום כבר נוצר. לוחצים <b class="ui">העתקת קישור</b> ושולחים אותו בעצמכם.</p>
</div></details>
<details class="scn" id="s83"><summary>הופיע "הסכום גבוה מהיתרה לתשלום"</summary><div class="scn-body">
<p>בודקים שלא נוספה ספרה. מאשרים רק אם הלקוחה באמת שילמה יותר, כי הקבלה סופית.</p>
</div></details>
<details class="scn" id="s84"><summary>הופיעה תיבה "חשש לתשלום כפול או ביתר"</summary><div class="scn-body">
<figure><div class="frame"><div class="shot" data-s="deal-pay-risk" style="aspect-ratio:1044/1170" tabindex="0" role="button" aria-label="שולם חלק בהעברה, ונשאר צ&#x27;ק על מלוא הסכום, הגדלה"></div></div><figcaption>שולם חלק בהעברה, ונשאר צ'ק על מלוא הסכום</figcaption></figure>
<p>מה ששולם ומה שעוד צפוי להתקבל יחד עוברים את סכום העסקה. מבטלים את מה שמיותר: צ'ק, קישור או הוראת קבע. צ'ק שבוטל מחזירים ללקוחה.</p>
</div></details>
<details class="scn" id="s85"><summary>איך עוצרים הוראת קבע</summary><div class="scn-body">
<ol class="steps">
<li>נכנסים ל-SUMIT ועוצרים אותה שם.</li>
<li>אם מופיעה בעסקה התיבה "חשש לתשלום כפול", לוחצים <b class="ui">הוראת הקבע נעצרה ב-SUMIT</b>.</li>
</ol>
<div class="note warn"><strong>הכפתור במערכת לא עוצר חיובים</strong>הוא רק רושם שכבר עצרתם ב-SUMIT. בלי עצירה שם הכרטיס ימשיך להיות מחויב.</div>
</div></details>
<details class="scn" id="s86"><summary>הלקוחה החליפה כרטיס אשראי</summary><div class="scn-body">
<p>מטפלים ב-SUMIT, במקום שבו שמור הכרטיס.</p>
</div></details>
<h3>תרחישים: צ'קים וקבלות</h3>
<details class="scn" id="s87"><summary>צ'ק חזר</summary><div class="scn-body">
<p>לא מסמנים אותו כנפרע. לוחצים <b class="ui">מחיקה</b> ורושמים צ'ק או תשלום חדש. אם כבר סומן כנפרע והופקה קבלה, מטפלים בזיכוי מול הנהלת החשבונות.</p>
</div></details>
<details class="scn" id="s88"><summary>הלקוחה ביקשה לדחות צ'ק</summary><div class="scn-body">
<p>לוחצים <b class="ui">עריכה</b> ומשנים את תאריך הפירעון.</p>
</div></details>
<details class="scn" id="s89"><summary>סימנתי צ'ק כנפרע לפני הזמן</summary><div class="scn-body">
<p>לחיצה נוספת לא תבטל את זה, והקבלה כבר יצאה. פונים להנהלת החשבונות.</p>
</div></details>
<details class="scn" id="s90"><summary>אי אפשר לערוך או למחוק תשלום</summary><div class="scn-body">
<p>הופקה עליו קבלה, הוא הגיע מ-SUMIT, או שהצ'ק נפרע. תשלומים כאלה נעולים.</p>
</div></details>
<details class="scn" id="s91"><summary>רשמתי תשלום לפני שהופקה חשבונית</summary><div class="scn-body">
<p>התשלום נשמר. אחרי הפקת החשבונית לוחצים <b class="ui">הפקת קבלה</b> בשורת התשלום.</p>
</div></details>
<details class="scn" id="s92"><summary>התשלום נרשם, אבל הקבלה לא הופקה</summary><div class="scn-body">
<p>קוראים את הסיבה בהודעה, מתקנים ולוחצים <b class="ui">הפקת קבלה</b>. לא רושמים את התשלום פעם נוספת.</p>
</div></details>
<details class="scn" id="s93"><summary>המערכת שואלת "מאיזה עוסק להפיק את הקבלה?"</summary><div class="scn-body">
<p>החשבונית נרשמה כחיצונית, ולכן המערכת לא יודעת ממי היא יצאה. בוחרים את העוסק שהוציא אותה.</p>
</div></details>
<details class="scn" id="s94"><summary>הלקוחה צריכה קבלה לפני שהיא משלמת</summary><div class="scn-body">
<p>משתמשים ב<b class="ui">הפקת קבלה לפני תשלום</b>. היא יוצאת על מלוא החשבונית, פעם אחת, ורק אם עוד לא הופקו קבלות אחרות. זה למקרים חריגים.</p>
</div></details>
<details class="scn" id="s95"><summary>הלקוחה איבדה את הקבלה</summary><div class="scn-body">
<p>הקבלה נמצאת ב-SUMIT, ומשם אפשר לשלוח אותה שוב.</p>
</div></details>
</section>
<section class="chapter" id="collections"><h2><span class="num">12</span>גבייה ותשלומים</h2>
<p class="lead-text">כל מי שצריך לשלם, במסך אחד.</p>
<figure><div class="frame"><div class="shot" data-s="collections" style="aspect-ratio:1360/1317" tabindex="0" role="button" aria-label="עסקאות ממתינות וצ&#x27;קים במעקב, הגדלה"></div></div><figcaption>עסקאות ממתינות וצ'קים במעקב</figcaption></figure>
<ul>
<li><strong>סך פתוח לגבייה</strong>: יתרות שנשלחו עליהן חשבונית או קישור, אחרי ניכוי צ'קים.</li>
<li><strong>צפי תשלום</strong>: התאריך שנקבע בעסקה, ולידו המצב: באיחור, לגבייה או טרם הגיע המועד.</li>
<li>לחיצה על <b class="ui">רישום תשלום</b> פותחת את העסקה.</li>
<li><strong>צ'קים במעקב</strong> מציג כל צ'ק שעוד לא נפרע.</li>
</ul>
<h3>סינון</h3>
<p>אפשר לסנן לפי לקוחה, חודש, סטטוס ואמצעי תשלום, ולסמן כמה ערכים בכל סינון. החודש הוא צפי התשלום של עסקה, או מועד הפירעון של צ'ק.</p>
<p>הסינון חל על העסקאות ועל הצ'קים, וגם הסכום ומספר העסקאות למעלה מתעדכנים לפיו. לחזרה לרשימה המלאה לוחצים <b class="ui">ניקוי הסינון</b>.</p>
<h3>תרחישים</h3>
<details class="scn" id="s96"><summary>למה הסכום כאן שונה ממסך העבודה</summary><div class="scn-body">
<p>במסך העבודה היתרה כוללת גם עסקאות שעוד לא נשלחה עליהן חשבונית, וגם סכומים שמכוסים בצ'קים.</p>
</div></details>
<details class="scn" id="s97"><summary>לקוחה חייבת ולא מופיעה כאן</summary><div class="scn-body">
<p>עוד לא נשלחה אליה חשבונית או קישור לתשלום, או שהיתרה מכוסה בצ'קים.</p>
</div></details>
<details class="scn" id="s98"><summary>הדרך המהירה לתזכר לקוחות</summary><div class="scn-body">
<p>פותחים את "באיחור — לתזכר" במסך העבודה, נכנסים לכל עסקה ולוחצים <b class="ui">שליחה חוזרת</b> לקישור או מתקשרים. הטלפון נמצא בכרטיס הלקוחה.</p>
</div></details>
</section>
<section class="chapter" id="subscriptions"><h2><span class="num">13</span>מנויים</h2>
<p class="lead-text">מנוי נפתח לבד כשיוצרים עסקה עם מארז מנוי. בלשונית מנוי מנהלים את 10 המשלוחים.</p>
<figure><div class="frame"><div class="shot" data-s="cust-subscription" style="aspect-ratio:1360/1290" tabindex="0" role="button" aria-label="מנוי פעיל עם שלוש תוכניות שנשלחו, הגדלה"></div></div><figcaption>מנוי פעיל עם שלוש תוכניות שנשלחו</figcaption></figure>
<h3>סימון חודשי</h3>
<ol class="steps">
<li>בכרטיס הלקוחה פותחים את לשונית <b class="ui">מנוי</b>.</li>
<li>בשורה של החודש בוחרים תוכנית או מארז.</li>
<li>אחרי ששלחתם, לוחצים <b class="ui">סימון כנשלחה</b>. נרשמים התאריך ומי סימנה.</li>
</ol>
<div class="note info"><strong>סימון אינו שליחה</strong>הסימון רק רושם שהתוכנית סופקה. את החומרים עצמם שולחים מלשונית <b class="ui">חומרים</b>.</div>
<h3>כללים</h3>
<ul>
<li>10 חודשים עבריים, החל מהחודש שהוגדר בהגדרות. בשנה מעוברת אדר א' ואדר ב' הם שני חודשים.</li>
<li>התשלום החודשי הוא עשירית מהמחיר. אפשר לשנות אותו ידנית ב<b class="ui">עריכה</b>.</li>
<li>המנוי מסתיים לבד אחרי סימון התוכנית העשירית, או כשעוברים 10 החודשים.</li>
</ul>
<h3>ביטול מנוי</h3>
<figure><div class="frame"><div class="shot" data-s="sub-cancel" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="ביטול מנוי עם חישוב זיכוי, הגדלה"></div></div><figcaption>ביטול מנוי עם חישוב זיכוי</figcaption></figure>
<ol class="steps">
<li>לוחצים <b class="ui">ביטול מנוי</b> ובוחרים מאיזה חודש.</li>
<li>המערכת מחשבת זיכוי לפי מספר החודשים שנותרו. אפשר לשנות.</li>
<li>רושמים סיבה ומאשרים.</li>
<li>אם יש הוראת קבע, עוצרים אותה ב-SUMIT.</li>
<li>אם הופקה חשבונית, לוחצים <b class="ui">הפקת חשבונית זיכוי</b>.</li>
</ol>
<figure><div class="frame"><div class="shot" data-s="cust-sub-cancelled" style="aspect-ratio:1360/1278" tabindex="0" role="button" aria-label="מנוי שבוטל מחודש 4, הגדלה"></div></div><figcaption>מנוי שבוטל מחודש 4</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="credit-note" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חשבונית זיכוי למנוי, עם פירוט מה שולם ומה נוצל, הגדלה"></div></div><figcaption>חשבונית זיכוי למנוי, עם פירוט מה שולם ומה נוצל</figcaption></figure>
<div class="note warn"><strong>ביטול מנוי אינו הפיך</strong>גם העסקה מסומנת כמבוטלת. לחזרה למנוי פותחים עסקה חדשה.</div>
<h3>תרחישים</h3>
<details class="scn" id="s99"><summary>סימנתי בטעות תוכנית כנשלחה</summary><div class="scn-body">
<p>לוחצים <b class="ui">ביטול סימון</b>. הבחירה נשארת, ואפשר לשנות אותה.</p>
</div></details>
<details class="scn" id="s100"><summary>הופיע שהתוכנית כבר נשלחה או נבחרה</summary><div class="scn-body">
<p>אותה תוכנית קיימת בשורה אחרת. מאשרים רק אם הכפילות מכוונת.</p>
</div></details>
<details class="scn" id="s101"><summary>הופיעה אזהרה על שורה שדילגתי עליה</summary><div class="scn-body">
<p>שורה מוקדמת יותר עוד לא סומנה. בודקים שלא נשכח חודש.</p>
</div></details>
<details class="scn" id="s102"><summary>התוכנית שאני רוצה לא ברשימה</summary><div class="scn-body">
<p>היא לא כלולה במארז המנוי, או שהיא מושבתת. מוסיפים אותה בקטלוג עם <b class="ui">+ שיוך למנוי</b>.</p>
</div></details>
<details class="scn" id="s103"><summary>היא רוצה לדחות חודש</summary><div class="scn-body">
<p>משאירים את השורה פתוחה. שימו לב שהמנוי מסתיים בתום 10 החודשים גם אם נשארו שורות פתוחות.</p>
</div></details>
<details class="scn" id="s104"><summary>היא הצטרפה באמצע השנה</summary><div class="scn-body">
<p>בודקים את תאריך התחילה ואת החודש הראשון. מנוי שנפתח באמצע המחזור נספר מתחילת המחזור, ולכן סופרים איתה כמה תוכניות מגיעות לה ומעדכנים מחיר בהתאם.</p>
</div></details>
<details class="scn" id="s105"><summary>המנוי הסתיים, והיא רוצה עוד שנה</summary><div class="scn-body">
<p>פותחים עסקה חדשה עם המנוי של השנה הבאה. היא תסומן "מנויה לשעבר — זכאית לאחוז הנחה", ואת אחוז ההנחה ממלאים בעסקה.</p>
</div></details>
<details class="scn" id="s106"><summary>המנוי בוטל, ונשארו חומרים מחודשים קודמים</summary><div class="scn-body">
<p>עדיין אפשר לשלוח חומרים של חודשים שלפני הביטול.</p>
</div></details>
<details class="scn" id="s107"><summary>"סכום הזיכוי" בחלון הזיכוי שונה מהסכום בביטול</summary><div class="scn-body">
<p>המערכת מציעה את מה שבאמת צריך להחזיר: מה ששולם פחות מה שנוצל. בדוגמה שולמו 2,000 ונוצלו 1,260, ולכן מוצע 740.</p>
</div></details>
</section>
<section class="chapter" id="materials"><h2><span class="num">14</span>שליחת חומרים</h2>
<p class="lead-text">שולחים קבצים וקישורים, ורואים אם התקבלו.</p>
<figure class="tall"><div class="frame"><div class="shot" data-s="cust-materials" style="aspect-ratio:1360/994" tabindex="0" role="button" aria-label="לשונית חומרים, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>לשונית חומרים</figcaption></figure>
<ol class="steps">
<li>בוחרים תוכנית שנרכשה.</li>
<li>מצרפים קבצים או מוסיפים קישור. אפשר גם וגם.</li>
<li>בוחרים נוסח מייל. ב<b class="ui">עריכת המייל</b> משנים אותו לשליחה הזו בלבד.</li>
<li>בודקים נמענים. ברירת המחדל היא אנשי הקשר הראשיים.</li>
<li>לוחצים <b class="ui">תצוגה מקדימה</b>, ואז <b class="ui">שליחה באמצעות Smove</b>.</li>
</ol>
<figure><div class="frame"><div class="shot" data-s="mat-email" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="עריכת נוסח המייל לשליחה אחת, הגדלה"></div></div><figcaption>עריכת נוסח המייל לשליחה אחת</figcaption></figure>
<p>במייל יש שני כפתורים: "להורדת החומרים" ו"קיבלתי, תודה". כשהלקוחה לוחצת על השני, הסטטוס מתעדכן.</p>
<figure><div class="frame"><div class="shot" data-s="mat-ack" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="מה הלקוחה רואה אחרי האישור, הגדלה"></div></div><figcaption>מה הלקוחה רואה אחרי האישור</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>סטטוס</th><th>משמעות</th></tr></thead><tbody>
<tr><td>ממתין לאישור</td><td>נשלח ועוד לא אושר.</td></tr>
<tr><td>התקבל, תודה</td><td>הלקוחה אישרה.</td></tr>
<tr><td>טופל ידנית</td><td>סימנתם שאין צורך באישור.</td></tr>
</tbody></table></div>
<h3>תרחישים</h3>
<details class="scn" id="s108"><summary>התוכנית לא מופיעה ברשימה</summary><div class="scn-body">
<div class="table-wrap"><table><thead><tr><th>מה כתוב</th><th>סיבה</th></tr></thead><tbody>
<tr><td>אין תוכנית עם חוזה חתום</td><td>החוזה עוד לא נחתם. מבקשים חתימה, או מסמנים חוזה שנחתם על נייר.</td></tr>
<tr><td>הלקוחה עדיין לא רכשה תוכניות</td><td>אין לה עסקה.</td></tr>
</tbody></table></div>
</div></details>
<details class="scn" id="s109"><summary>העלאת הקובץ נכשלה</summary><div class="scn-body">
<p>קובץ יכול להיות עד 95MB, וכל הקבצים יחד עד 100MB. סרטון גדול מעלים ל-Google Drive או ליוטיוב ומוסיפים כקישור.</p>
</div></details>
<details class="scn" id="s110"><summary>הלקוחה לא מצליחה לפתוח קישור</summary><div class="scn-body">
<p>בודקים שהקישור פתוח לכל מי שמחזיק בו. ב-Google Drive זו הגדרת השיתוף.</p>
</div></details>
<details class="scn" id="s111"><summary>היא לא אישרה קבלה</summary><div class="scn-body">
<p>תזכורת אחת נשלחת אוטומטית אחרי מספר השעות שהוגדר בהגדרות. אם אישרה בטלפון, לוחצים <b class="ui">סימון כטופל</b>.</p>
</div></details>
<details class="scn" id="s112"><summary>שלחתי קובץ שגוי</summary><div class="scn-body">
<p>אי אפשר להחזיר מייל. שולחים שוב עם הקובץ הנכון ומעדכנים אותה.</p>
</div></details>
<details class="scn" id="s113"><summary>הופיע "נרשמו במערכת, אך שליחתם נכשלה"</summary><div class="scn-body">
<p>המייל לא יצא. בודקים את הסיבה ביומן הפעילות ושולחים שוב.</p>
</div></details>
</section>
<section class="chapter" id="mailing"><h2><span class="num">15</span>רשימות תפוצה</h2>
<p class="lead-text">מייל אחד להרבה נמענים.</p>
<figure class="tall"><div class="frame"><div class="shot" data-s="mailing" style="aspect-ratio:1360/2358" tabindex="0" role="button" aria-label="הרשימות וטופס השליחה, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>הרשימות וטופס השליחה</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>רשימה</th><th>מי בה</th></tr></thead><tbody>
<tr><td>כללית</td><td>כל הלידים והלקוחות</td></tr>
<tr><td>תוכנית</td><td>מי שרכשה או התעניינה בתוכנית</td></tr>
<tr><td>מנויים</td><td>מנויות פעילות</td></tr>
<tr><td>מנויים לשעבר</td><td>מנוי שהסתיים או בוטל</td></tr>
<tr><td>ספקים</td><td>כל הספקים</td></tr>
</tbody></table></div>
<p>הרשימות מתעדכנות לבד. לא מוסיפים אליהן ידנית.</p>
<h3>שליחת דיוור</h3>
<ol class="steps">
<li>בוחרים רשימה אחת או יותר. מי שנמצאת בכמה רשימות תקבל מייל אחד.</li>
<li>מסננים לפי בעלות בית הספר, אם צריך.</li>
<li>בוחרים תבנית או כותבים נושא ותוכן.</li>
<li>מצרפים קבצים או קישורים.</li>
<li>לוחצים <b class="ui">תצוגה מקדימה</b> ושולחים בדיקה לעצמכם.</li>
<li>לוחצים <b class="ui">שליחה לרשימות</b>, בודקים את מספר הנמענים ומאשרים.</li>
</ol>
<div class="note warn"><strong>אין ביטול אחרי אישור</strong>תמיד שולחים קודם בדיקה לעצמכם, ובודקים את מספר הנמענים בחלון האישור.</div>
<h3>תרחישים</h3>
<details class="scn" id="s114"><summary>הופיע "ברשימות שנבחרו אין נמענים"</summary><div class="scn-body">
<p>הסינון לפי בעלות צר מדי, או שאין כתובות דוא"ל. מסמנים בעלויות נוספות, כולל <b class="ui">ללא בעלות</b>.</p>
</div></details>
<details class="scn" id="s115"><summary>לקוחה לא קיבלה דיוור</summary><div class="scn-body">
<p>בודקים שהיא ברשימה, שיש לה דוא"ל, שאיש הקשר אינו חשבונאי בלבד ושלא הסירה את עצמה מהדיוור.</p>
</div></details>
<details class="scn" id="s116"><summary>הופיע "אי אפשר למלא את השדות"</summary><div class="scn-body">
<p>בדיוור אין שדות אישיים כמו שם בית הספר. מוחקים אותם מהנושא ומהתוכן.</p>
</div></details>
<details class="scn" id="s117"><summary>יש לי עיצוב <bdi>HTML</bdi> מוכן</summary><div class="scn-body">
<p>בוחרים <b class="ui"><bdi>HTML</bdi> משלי</b>, מעלים קובץ או מדביקים קוד. הוא נשלח כמו שהוא, בלי המסגרת של כפיים.</p>
</div></details>
<details class="scn" id="s118"><summary>השליחה בסטטוס "נכשל"</summary><div class="scn-body">
<p>נכנסים ליומן הפעילות לראות את הסיבה. לפני ששולחים שוב, בודקים ב-Smove אם חלק כבר יצא.</p>
</div></details>
</section>
<section class="chapter" id="suppliers"><h2><span class="num">16</span>ספקים, הוצאות ודוח</h2>
<p class="lead-text">שלוש לשוניות: ספקים, הוצאות ודוח הכנסות והוצאות.</p>
<h3>ספקים</h3>
<figure><div class="frame"><div class="shot" data-s="suppliers" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="רשימת הספקים, הגדלה"></div></div><figcaption>רשימת הספקים</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="supplier-new" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="ספק חדש, הגדלה"></div></div><figcaption>ספק חדש</figcaption></figure>
<h3>הוצאות וחשבוניות</h3>
<figure><div class="frame"><div class="shot" data-s="expenses" style="aspect-ratio:1360/949" tabindex="0" role="button" aria-label="הוצאות, עם מצב החשבונית לכל שורה, הגדלה"></div></div><figcaption>הוצאות, עם מצב החשבונית לכל שורה</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="expense-new" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="רישום הוצאה, הגדלה"></div></div><figcaption>רישום הוצאה</figcaption></figure>
<ol class="steps">
<li>לוחצים <b class="ui">+ הוצאה חדשה</b> וממלאים תאריך, סכום וספק.</li>
<li>משייכים לתוכנית אם ההוצאה שייכת לה. זה משפיע על הדוח.</li>
<li>מעלים חשבונית, או לוחצים <b class="ui">בקשה מהספק במייל</b>.</li>
</ol>
<p>הספק מקבל קישור לדף העלאה, בלי סיסמה. ברגע שהעלה, החשבונית מופיעה אצלכם.</p>
<figure><div class="frame"><div class="shot" data-s="supplier-upload" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="מה הספק רואה, הגדלה"></div></div><figcaption>מה הספק רואה</figcaption></figure>
<p><b class="ui">בקשת חשבוניות מכל הספקים</b> שולחת מייל אחד לכל ספק, עם כל החשבוניות שחסרות לו.</p>
<h3>דוח הכנסות והוצאות</h3>
<figure><div class="frame"><div class="shot" data-s="cashflow" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="הדוח עם סינון לפי שנה, חודש ותוכנית, הגדלה"></div></div><figcaption>הדוח עם סינון לפי שנה, חודש ותוכנית</figcaption></figure>
<ul>
<li>לחיצה על שורה פותחת את הפירוט.</li>
<li><b class="ui"><bdi>PDF</bdi> מקוצר</b> מציג סיכומים בלבד. <b class="ui"><bdi>PDF</bdi> מפורט</b> מציג כל תשלום והוצאה.</li>
<li>הכנסה ממנוי מחולקת שווה על 10 חודשי המנוי.</li>
</ul>
<h3>תרחישים</h3>
<details class="scn" id="s119"><summary>אין כפתור מחיקה לספק</summary><div class="scn-body">
<p>כבר רשומות עבורו הוצאות. אפשר רק לערוך.</p>
</div></details>
<details class="scn" id="s120"><summary>אין כפתור מחיקה להוצאה</summary><div class="scn-body">
<p>מצורפת אליה חשבונית. מוחקים קודם את החשבונית.</p>
</div></details>
<details class="scn" id="s121"><summary>כפתור "בקשה מהספק במייל" אפור</summary><div class="scn-body">
<p>לספק אין דוא"ל. מוסיפים בכרטיס הספק.</p>
</div></details>
<details class="scn" id="s122"><summary>הופיע "קיים כבר ספק בשם"</summary><div class="scn-body">
<p>משתמשים בקיים. מאשרים רק אם אלה באמת שני ספקים שונים.</p>
</div></details>
<details class="scn" id="s123"><summary>הספק העלה קובץ שגוי</summary><div class="scn-body">
<p>לוחצים <b class="ui">מחיקה</b> ליד החשבונית ושולחים בקשה חוזרת.</p>
</div></details>
<details class="scn" id="s124"><summary>הדוח ריק</summary><div class="scn-body">
<p>באחד הסינונים לא נבחר דבר. לוחצים <b class="ui">ניקוי</b>.</p>
</div></details>
<details class="scn" id="s125"><summary>ההכנסה ממנוי בדוח קטנה ממה ששולם</summary><div class="scn-body">
<p>זה תקין. גם אם שולם הכול מראש, הדוח מחלק את הסכום על פני חודשי המנוי.</p>
</div></details>
<details class="scn" id="s126"><summary>הנהלת החשבונות מבקשת את ההוצאות</summary><div class="scn-body">
<p>בלשונית <b class="ui">הוצאות</b> לוחצים <b class="ui">ייצוא לאקסל</b>.</p>
</div></details>
</section>
<section class="chapter" id="catalog"><h2><span class="num">17</span>קטלוג</h2>
<p class="lead-text">תוכניות, מארזים ומנויים, עם מחירים לפי מספר כיתות.</p>
<figure class="tall"><div class="frame"><div class="shot" data-s="catalog-programs" style="aspect-ratio:1360/1454" tabindex="0" role="button" aria-label="טבלת התוכניות, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>טבלת התוכניות</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="catalog-new" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="תוכנית חדשה, הגדלה"></div></div><figcaption>תוכנית חדשה</figcaption></figure>
<ul>
<li><strong>מחיר 1–2 כיתות</strong> הוא הבסיס. אם מדרגה אחרת ריקה, היא זהה לו.</li>
<li><strong>תוכנית פרימיום</strong> מזכה מנויות ב-10%.</li>
<li><strong>חוזה ברירת מחדל</strong> קובע איזה חוזה יופק בעסקה.</li>
</ul>
<figure><div class="frame"><div class="shot" data-s="catalog-sub" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="מנוי והתוכניות שהוא כולל, הגדלה"></div></div><figcaption>מנוי והתוכניות שהוא כולל</figcaption></figure>
<h3>תרחישים</h3>
<details class="scn" id="s127"><summary>הכנת מנוי לשנה חדשה</summary><div class="scn-body">
<ol class="steps">
<li>יוצרים את התוכניות החודשיות החדשות.</li>
<li>לוחצים <b class="ui">+ מנוי חדש</b>, נותנים שם ומחיר ובוחרים שנת לימודים.</li>
<li>לוחצים <b class="ui">+ שיוך למנוי</b> ומוסיפים תוכניות ומארזים.</li>
<li>משביתים את המנוי הישן כשמפסיקים למכור אותו.</li>
</ol>
</div></details>
<details class="scn" id="s128"><summary>שיניתי מחיר. מה קורה לעסקאות קיימות</summary><div class="scn-body">
<p>הן לא משתנות. המחיר החדש חל רק על עסקאות והצעות חדשות.</p>
</div></details>
<details class="scn" id="s129"><summary>איך מוחקים תוכנית</summary><div class="scn-body">
<p>לא מוחקים, אלא <b class="ui">השבתה</b>. היא נעלמת מרשימות הבחירה, וההיסטוריה נשמרת.</p>
</div></details>
<details class="scn" id="s130"><summary>הופיע "למנוי יש לבחור את שנת הלימודים שלו"</summary><div class="scn-body">
<p>שנת לימודים היא חובה במנוי. בלעדיה אי אפשר לדעת מתי הוא מסתיים.</p>
</div></details>
<details class="scn" id="s131"><summary>רוצים מארז בתוך מארז</summary><div class="scn-body">
<p>רק מנוי יכול לכלול מארזים. מארז רגיל כולל תוכניות בלבד.</p>
</div></details>
</section>
<section class="chapter" id="config"><h2><span class="num">18</span>הגדרות מערכת</h2>
<p class="lead-text">תשע לשוניות. שינוי כאן משפיע על כל המשתמשות.</p>
<h3>מנויים</h3>
<figure><div class="frame"><div class="shot" data-s="set-subscriptions" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חודש תחילת מנוי. שינוי חל רק על מנויים חדשים, הגדלה"></div></div><figcaption>חודש תחילת מנוי. שינוי חל רק על מנויים חדשים</figcaption></figure>
<h3>מקורות ליד ואמצעי תשלום</h3>
<figure><div class="frame"><div class="shot" data-s="set-leads" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="מקורות הפנייה שמופיעים בליד חדש, הגדלה"></div></div><figcaption>מקורות הפנייה שמופיעים בליד חדש</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="set-payment" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="אמצעי התשלום שמופיעים בעסקה, הגדלה"></div></div><figcaption>אמצעי התשלום שמופיעים בעסקה</figcaption></figure>
<h3>עוסקים</h3>
<figure><div class="frame"><div class="shot" data-s="set-entities" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="העוסקים שמהם מפיקים חשבוניות, הגדלה"></div></div><figcaption>העוסקים שמהם מפיקים חשבוניות</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="entity-new" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="הוספת עוסק, הגדלה"></div></div><figcaption>הוספת עוסק</figcaption></figure>
<h3>תבניות דואר</h3>
<figure><div class="frame"><div class="shot" data-s="set-mail" style="aspect-ratio:1360/851" tabindex="0" role="button" aria-label="המיילים שהמערכת שולחת, הגדלה"></div></div><figcaption>המיילים שהמערכת שולחת</figcaption></figure>
<figure class="tall"><div class="frame"><div class="shot" data-s="mail-template" style="aspect-ratio:1360/2177" tabindex="0" role="button" aria-label="עריכת תבנית: נוסח, שדות ותצוגה מקדימה, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>עריכת תבנית: נוסח, שדות ותצוגה מקדימה</figcaption></figure>
<p>מילים בסוגריים מסולסלים, כמו {{תוכנית}}, מתמלאות לבד. מוסיפים אותן בכפתורים שמתחת לנוסח ולא מקלידים ידנית.</p>
<h3>תבניות מסמכים</h3>
<figure><div class="frame"><div class="shot" data-s="set-docs" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="תבניות הצעת מחיר, טופס הזמנה וחוזה, הגדלה"></div></div><figcaption>תבניות הצעת מחיר, טופס הזמנה וחוזה</figcaption></figure>
<figure><div class="frame"><div class="shot" data-s="doc-template" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="עריכת נוסח חוזה והוספת שדות, הגדלה"></div></div><figcaption>עריכת נוסח חוזה והוספת שדות</figcaption></figure>
<h3>אינטגרציות</h3>
<figure class="tall"><div class="frame"><div class="shot" data-s="set-integrations" style="aspect-ratio:1360/1375" tabindex="0" role="button" aria-label="חיבורים ל-Smove, לדף הנחיתה ול-SUMIT, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>חיבורים ל-Smove, לדף הנחיתה ול-SUMIT</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>חיבור</th><th>מה מפסיק לעבוד כשהוא מושבת</th></tr></thead><tbody>
<tr><td>Smove</td><td>כל המיילים: מסמכים, חומרים, תזכורות ודיוור.</td></tr>
<tr><td>SUMIT</td><td>חשבוניות, קבלות וסליקה.</td></tr>
<tr><td>דף הנחיתה</td><td>קליטת לידים אוטומטית.</td></tr>
</tbody></table></div>
<h3>גיבוי</h3>
<figure><div class="frame"><div class="shot" data-s="set-backup" style="aspect-ratio:1360/857" tabindex="0" role="button" aria-label="הגדרת הגיבוי השבועי, הגדלה"></div></div><figcaption>הגדרת הגיבוי השבועי</figcaption></figure>
<ol class="steps">
<li>בוחרים למי יורד הגיבוי.</li>
<li>קובעים סיסמה באורך 8 תווים לפחות.</li>
<li>הקובץ נוצר בכל יום ראשון ויורד לתיקיית ההורדות בכניסה הראשונה של המשתמשת שנבחרה.</li>
</ol>
<div class="note warn"><strong>רושמים את הסיסמה מחוץ למערכת</strong>בלי הסיסמה אי אפשר לפתוח את הגיבוי, ואין דרך לשחזר אותה.</div>
<h3>תרחישים</h3>
<details class="scn" id="s132"><summary>שיניתי תבנית. מה קורה למסמכים שנשלחו</summary><div class="scn-body">
<p>הם לא משתנים. הנוסח החדש חל על מסמכים שיופקו מעכשיו.</p>
</div></details>
<details class="scn" id="s133"><summary>לא ניתן לשנות סיווג של עוסק</summary><div class="scn-body">
<p>כבר הופקו ממנו מסמכים. מוסיפים עוסק חדש ומשביתים את הישן.</p>
</div></details>
<details class="scn" id="s134"><summary>איך בודקים ש-SUMIT מחובר</summary><div class="scn-body">
<p>לוחצים <b class="ui">בדיקת חיבור</b> בכרטיס העוסק. אם נכשל, בודקים את מספר החברה ואת המפתח.</p>
</div></details>
<details class="scn" id="s135"><summary>החלפתי מפתח API, והשדה נראה ריק</summary><div class="scn-body">
<p>זה תקין. המפתח נשמר ומוצגות רק הספרות האחרונות. ממלאים רק כדי להחליף.</p>
</div></details>
<details class="scn" id="s136"><summary>רוצים להתנסות בלי להוציא מסמכים אמיתיים</summary><div class="scn-body">
<p>מדליקים <b class="ui">מצב בדיקה</b> ב-SUMIT. נוצרות טיוטות בלבד, ואין חיוב בפועל. זוכרים לכבות בסיום. מצב זה לא עוצר מיילים אחרים.</p>
</div></details>
<details class="scn" id="s137"><summary>לא ירד גיבוי השבוע</summary><div class="scn-body">
<p>המשתמשת שנבחרה צריכה להיכנס למערכת, והדפדפן צריך לאפשר הורדות. בודקים גם שבלשונית לא כתוב "לא פעיל".</p>
</div></details>
</section>
<section class="chapter" id="import"><h2><span class="num">19</span>יבוא נתונים מאקסל</h2>
<p class="lead-text">להעברת נתונים שהיו לפני המערכת. הסדר חשוב.</p>
<ol class="steps">
<li><strong>לקוחות</strong> ואנשי קשר.</li>
<li><strong>תוכניות, מארזים ומנויים.</strong></li>
<li><strong>עסקאות</strong>, כולל מסמכים ותשלומים שכבר נעשו.</li>
</ol>
<p>עסקאות נשענות על לקוחות ועל תוכניות, ולכן הן תמיד אחרונות.</p>
<h3>איך מייבאים</h3>
<figure><div class="frame"><div class="shot" data-s="set-import" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="הורדת קובץ למילוי והעלאתו, הגדלה"></div></div><figcaption>הורדת קובץ למילוי והעלאתו</figcaption></figure>
<ol class="steps">
<li>לוחצים <b class="ui">הורדת קובץ אקסל</b> וממלאים. לא משנים את שמות העמודות.</li>
<li>מעלים. הבדיקה מתחילה לבד, ועוד לא נשמר דבר.</li>
<li>מתקנים שגיאות על המסך ולוחצים <b class="ui">שמירת התיקונים ובדיקה מחדש</b>.</li>
<li>מייבאים את השורות התקינות.</li>
</ol>
<figure><div class="frame"><div class="shot" data-s="import-check" style="aspect-ratio:1360/1237" tabindex="0" role="button" aria-label="שורות עם שגיאות, עם אפשרות תיקון במסך, הגדלה"></div></div><figcaption>שורות עם שגיאות, עם אפשרות תיקון במסך</figcaption></figure>
<div class="table-wrap"><table><thead><tr><th>צבע בתוצאות</th><th>משמעות</th></tr></thead><tbody>
<tr><td>ירוק</td><td>לקוחות שאנשי הקשר שלהן נמצאו ב-Smove.</td></tr>
<tr><td>כתום</td><td>אנשי קשר שלא נמצאו ב-Smove. פותחים את השורה ומאשרים שייפתחו שם.</td></tr>
<tr><td>אדום</td><td>פרטים שגויים. השורה לא תיובא עד שתתוקן.</td></tr>
</tbody></table></div>
<div class="note warn"><strong>בודקים היטב לפני יבוא לקוחות</strong>אי אפשר למחוק לקוחות אחרי היבוא. כדאי להתחיל בקובץ של שתיים או שלוש שורות.</div>
<h3>תרחישים</h3>
<details class="scn" id="s138"><summary>כפתור היבוא אפור</summary><div class="scn-body">
<p>יש אנשי קשר שלא נמצאו ב-Smove, ועוד לא אישרתם לפתוח אותם. פותחים את הקבוצה הכתומה ומסמנים את האישור.</p>
</div></details>
<details class="scn" id="s139"><summary>העלאת הקובץ נתקעת</summary><div class="scn-body">
<p>בודקים שזה קובץ <bdi>xlsx</bdi> עד 10MB, סוגרים אותו באקסל, מרעננים ומנסים שוב. אם זה חוזר, מנסים דפדפן או רשת אחרת, כי חלק מתוכנות סינון האינטרנט חוסמות העלאת קבצים.</p>
</div></details>
<details class="scn" id="s140"><summary>הופיע "הקובץ כבר אינו זמין"</summary><div class="scn-body">
<p>עבר זמן רב מהבדיקה. מעלים שוב.</p>
</div></details>
<details class="scn" id="s141"><summary>בית ספר כבר קיים במערכת</summary><div class="scn-body">
<p>השורה לא תיובא, כדי שלא תיווצר כפילות. עדכונים עושים בכרטיס הלקוחה.</p>
</div></details>
<details class="scn" id="s142"><summary>חלק מהשורות שגויות. האם לחכות</summary><div class="scn-body">
<p>לא חייבים. אפשר לייבא את התקינות ולהעלות אחר כך קובץ מתוקן. מה שכבר יובא יזוהה כקיים.</p>
</div></details>
<details class="scn" id="s143"><summary>האם היבוא שולח משהו ללקוחות</summary><div class="scn-body">
<p>מסמכים וקבלות מהעבר נרשמים כחיצוניים, ולא נשלחים. העסקאות מסומנות כעסקאות עבר ולא יוצרות משימות. אנשי הקשר כן מצטרפים לרשימת התפוצה ב-Smove.</p>
</div></details>
</section>
<section class="chapter" id="users"><h2><span class="num">20</span>משתמשות והרשאות</h2>
<p class="lead-text">מי נכנסת למערכת, מה היא רואה ומה היא יכולה לשנות.</p>
<figure class="tall"><div class="frame"><div class="shot" data-s="users" style="aspect-ratio:1360/2248" tabindex="0" role="button" aria-label="משתמשות, תפקידים והוספה, הגדלה"></div><span class="more">לחיצה מציגה את המסך המלא</span></div><figcaption>משתמשות, תפקידים והוספה</figcaption></figure>
<figure class="small"><div class="frame"><div class="shot" data-s="users-role" style="aspect-ratio:524/586" tabindex="0" role="button" aria-label="הרשאות של תפקיד, הגדלה"></div></div><figcaption>הרשאות של תפקיד</figcaption></figure>
<ul>
<li><strong>צפייה</strong>: הדף מופיע בתפריט ונפתח.</li>
<li><strong>עריכה</strong>: אפשר גם לשמור ולשנות.</li>
<li>כל סימון נשמר מיד וחל על כל מי שבתפקיד.</li>
</ul>
<h3>תרחישים</h3>
<details class="scn" id="s144"><summary>עובדת חדשה</summary><div class="scn-body">
<ol class="steps">
<li>בתחתית הדף ממלאים שם, תפקיד, אימייל מערכת ואימייל אישי.</li>
<li>לוחצים <b class="ui">הוספת משתמשת</b>.</li>
<li>מופיעה סיסמה ראשונית. מעתיקים אותה מיד ומוסרים באופן פרטי.</li>
</ol>
</div></details>
<details class="scn" id="s145"><summary>מישהי שכחה סיסמה</summary><div class="scn-body">
<p>לוחצים <b class="ui">איפוס סיסמה</b>. הסיסמה הקודמת מפסיקה לעבוד, ומוצגת חדשה.</p>
</div></details>
<details class="scn" id="s146"><summary>עובדת עזבה</summary><div class="scn-body">
<p>לוחצים <b class="ui">עריכה</b>, מסירים את הסימון <b class="ui">משתמשת פעילה</b> ושומרים. ההיסטוריה שלה נשמרת. כדאי להעביר את הלידים והתזכורות הפתוחים שלה למשתמשת אחרת.</p>
</div></details>
<details class="scn" id="s147"><summary>לא מצליחה להסיר הרשאה מעצמי</summary><div class="scn-body">
<p>המערכת מונעת מכם לנעול את עצמכם בחוץ. משתמשת אחרת עם הרשאה יכולה לעשות זאת.</p>
</div></details>
<details class="scn" id="s148"><summary>עובדת רואה יותר ממה שצריך</summary><div class="scn-body">
<p>משנים את התפקיד שלה, או מסירים סימון מהתפקיד. שינוי בתפקיד משפיע על כל מי ששייכת אליו.</p>
</div></details>
</section>
<section class="chapter" id="activity"><h2><span class="num">21</span>יומן פעילות וחיפוש</h2>
<p class="lead-text">מי עשתה מה ומתי, ואיך מוצאים כל דבר.</p>
<figure><div class="frame"><div class="shot" data-s="activity-log" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="יומן הפעילות, הגדלה"></div></div><figcaption>יומן הפעילות</figcaption></figure>
<p>אפשר לסנן לפי משתמשת, לקוחה, סוג פעולה ותאריכים. "מערכת חיצונית · אוטומטי" היא פעולה שהמערכת או הלקוחה ביצעה.</p>
<figure><div class="frame"><div class="shot" data-s="search" style="aspect-ratio:1360/850" tabindex="0" role="button" aria-label="חיפוש גלובלי, הגדלה"></div></div><figcaption>חיפוש גלובלי</figcaption></figure>
<p>מחפשים לפי שם בית ספר, איש קשר, טלפון או דוא"ל, החל משני תווים. לקוחה שהייתה ליד מופיעה פעמיים: פותחים את התוצאה עם התגית <b class="ui">לקוחה</b>.</p>
<h3>תרחישים</h3>
<details class="scn" id="s149"><summary>מי שינתה את הסטטוס</summary><div class="scn-body">
<p>מסננים לפי הלקוחה וקוראים את התיאור. מופיעים הערך הקודם, החדש ושם המשתמשת.</p>
</div></details>
<details class="scn" id="s150"><summary>מייל לא יצא, ואני רוצה לדעת למה</summary><div class="scn-body">
<p>מסננים לפי הלקוחה ומחפשים שורה שמסתיימת ב"נכשלה". הסיבה כתובה בתיאור.</p>
</div></details>
<details class="scn" id="s151"><summary>החיפוש לא מוצא</summary><div class="scn-body">
<p>מנסים חלק מהשם, או את הטלפון. אם יש לכם הרשאה ללידים בלבד, לקוחות לא יופיעו.</p>
</div></details>
</section>
<section class="chapter" id="stories"><h2><span class="num">22</span>תרחישים מקצה לקצה</h2>
<p class="lead-text">מקרים שלמים, צעד אחר צעד.</p>
<details class="scn" id="s152"><summary>בית ספר חדש, מהפנייה ועד החומרים</summary><div class="scn-body">
<ol class="steps">
<li><b class="ui">+ ליד חדש</b> עם דוא"ל, טלפון ושם בית הספר.</li>
<li>מתעדים שיחה ומוסיפים תוכניות מבוקשות.</li>
<li>יוצרים הצעת מחיר ושולחים.</li>
<li>היא מאשרת. לקוחה, עסקה, טופס הזמנה וחוזה נוצרים ונשלחים לבד.</li>
<li>אחרי החתימה מפיקים חשבונית.</li>
<li>שולחים קישור לתשלום.</li>
<li>אחרי התשלום שולחים חומרים מלשונית <b class="ui">חומרים</b>.</li>
</ol>
</div></details>
<details class="scn" id="s153"><summary>לקוחה סיכמה הכול בטלפון ומשלמת בהעברה</summary><div class="scn-body">
<ol class="steps">
<li><b class="ui">+ לקוחה חדשה</b> ואז <b class="ui">+ עסקה חדשה</b>.</li>
<li>מפיקים ושולחים טופס הזמנה וחוזה.</li>
<li>מפיקים חשבונית.</li>
<li>כשההעברה נכנסת: <b class="ui">העברה בנקאית</b>, סכום ותאריך, <b class="ui">רישום תשלום והפקת קבלה</b>.</li>
</ol>
</div></details>
<details class="scn" id="s154"><summary>מנוי שנתי בהוראת קבע</summary><div class="scn-body">
<ol class="steps">
<li>עסקה חדשה עם מארז המנוי. המנוי נפתח לבד.</li>
<li>טופס הזמנה וחוזה, ואחריהם חשבונית על כל השנה.</li>
<li><b class="ui">הוראת קבע</b> ושליחת קישור. היא משלמת חודש ראשון, והשאר אוטומטי.</li>
<li>בכל חודש: שולחים חומרים ומסמנים את השורה ביומן האספקה.</li>
</ol>
</div></details>
<details class="scn" id="s155"><summary>מנוי עם 10 צ'קים</summary><div class="scn-body">
<ol class="steps">
<li>מפיקים חשבונית ובוחרים <b class="ui">צ'קים</b>.</li>
<li>ממלאים את הראשון, ולוחצים תשע פעמים <b class="ui">+ צ'ק נוסף</b>.</li>
<li>בודקים את מספר השורות והסכום, ורושמים.</li>
<li>בכל חודש מאשרים פירעון ממסך העבודה.</li>
</ol>
</div></details>
<details class="scn" id="s156"><summary>מנויה מבטלת באמצע השנה</summary><div class="scn-body">
<ol class="steps">
<li>סופרים כמה תוכניות סופקו ומסכמים מאיזה חודש הביטול.</li>
<li>עוצרים הוראת קבע ב-SUMIT, או מחזירים צ'קים עתידיים ומבטלים אותם בעסקה.</li>
<li><b class="ui">ביטול מנוי</b>, חודש, סכום וסיבה.</li>
<li><b class="ui">הפקת חשבונית זיכוי</b>, והחזר כספי אם מגיע.</li>
</ol>
</div></details>
<details class="scn" id="s157"><summary>לקוחה ותיקה עם רכזת חדשה</summary><div class="scn-body">
<ol class="steps">
<li><b class="ui">+ ליד חדש</b> בשם בית הספר. נפתח חלון "לקוחה קיימת".</li>
<li>בוחרים <b class="ui">כן, לפתוח ליד למעקב</b> ומוסיפים את הרכזת.</li>
<li>שולחים הצעת מחיר. היא מאשרת.</li>
<li>במסך העבודה מופיע "ממתינים לאישור". נכנסים לעסקה, בודקים ומאשרים.</li>
</ol>
</div></details>
<details class="scn" id="s158"><summary>חשבונית יצאה עם סכום שגוי</summary><div class="scn-body">
<ol class="steps">
<li>מפיקים חשבונית זיכוי על מלוא הסכום.</li>
<li>מבטלים את העסקה.</li>
<li>פותחים עסקה חדשה בסכום הנכון ומפיקים חשבונית.</li>
</ol>
<p>אם כבר התקבל תשלום, מתייעצים קודם עם הנהלת החשבונות.</p>
</div></details>
<details class="scn" id="s159"><summary>העסקה התחילה לפני שעברתם למערכת</summary><div class="scn-body">
<ol class="steps">
<li>פותחים עסקה.</li>
<li>רושמים את החוזה והחשבונית עם <b class="ui">+ רישום מסמך שנעשה מחוץ למערכת</b>.</li>
<li>רושמים תשלומים שכבר קיבלו קבלה ב<b class="ui">+ רישום תשלום וקבלה שנעשו מחוץ למערכת</b>.</li>
<li>ממשיכים מכאן כרגיל.</li>
</ol>
</div></details>
</section>
<section class="chapter" id="routine"><h2><span class="num">23</span>שגרת עבודה</h2>
<p class="lead-text">מה בודקים ומתי.</p>
<h3>כל בוקר</h3>
<ul>
<li>פותחים את מסך העבודה.</li>
<li>מטפלים בצ'קים לפירעון אחרי בדיקה בבנק.</li>
<li>עוברים על "הצעות מחיר שאושרו".</li>
<li>עוברים על "ממתין לטיפול", מהבאיחור ומטה.</li>
<li>בודקים את הפעמון.</li>
</ul>
<h3>כל שבוע</h3>
<ul>
<li>מתזכרים את מי שמופיעה ב"באיחור — לתזכר".</li>
<li>עוברים על לידים ללא מועד Follow Up.</li>
<li>ביום ראשון מוודאים שהגיבוי ירד.</li>
</ul>
<h3>כל חודש</h3>
<ul>
<li>מסמנים תוכניות שנשלחו למנויות.</li>
<li>מבקשים חשבוניות חסרות מהספקים.</li>
<li>מפיקים דוח הכנסות והוצאות.</li>
</ul>
<h3>לקראת שנת לימודים</h3>
<ul>
<li>יוצרים תוכניות ומנוי חדש בקטלוג.</li>
<li>מעדכנים מחירים ומספר כיתות בשנתון.</li>
<li>שולחים דיוור לרשימת <b class="ui">מנויים לשעבר</b>.</li>
</ul>
<h3>מה המערכת עושה לבד</h3>
<div class="table-wrap"><table><thead><tr><th>מתי</th><th>מה</th></tr></thead><tbody>
<tr><td>בכל לילה</td><td>מעדכנת משימות ומסיימת מנויים שעברו 10 חודשים.</td></tr>
<tr><td>כל 10 דקות</td><td>שולחת ל-Smove הצטרפויות והסרות שהמתינו בזמן תקלה.</td></tr>
<tr><td>08:00, ראשון עד חמישי</td><td>שולחת מייל תזכורות.</td></tr>
<tr><td>08:00 ו-20:00</td><td>בודקת תשלומים חדשים ב-SUMIT.</td></tr>
<tr><td>פעם ביום</td><td>שולחת תזכורת על חומרים שלא אושרו.</td></tr>
<tr><td>יום ראשון</td><td>מכינה גיבוי שבועי.</td></tr>
</tbody></table></div>
</section>
<section class="chapter" id="messages"><h2><span class="num">24</span>הודעות מערכת</h2>
<p class="lead-text">מוצאים את ההודעה שקיבלתם, ולצידה מה עושים.</p>
<h3>כניסה והרשאות</h3>
<div class="table-wrap"><table><thead><tr><th>הודעה</th><th>מה עושים</th></tr></thead><tbody>
<tr><td>אימייל או סיסמה שגויים</td><td>בודקים שפה ו-Caps Lock, או מבקשים איפוס.</td></tr>
<tr><td>המשתמשת אינה פעילה</td><td>פונים למנהלת.</td></tr>
<tr><td>אין לך הרשאת עריכה בדף</td><td>מבקשים הרשאה לתפקיד.</td></tr>
<tr><td>העסקה / המנוי עודכנו על ידי משתמשת אחרת</td><td>מרעננים ומבצעים שוב.</td></tr>
</tbody></table></div>
<h3>לידים ולקוחות</h3>
<div class="table-wrap"><table><thead><tr><th>הודעה</th><th>מה עושים</th></tr></thead><tbody>
<tr><td>מספר הטלפון אינו תקין</td><td>לפחות 7 ספרות.</td></tr>
<tr><td>ליד זה כבר הומר ללקוחה</td><td>עוברים לכרטיס הלקוחה.</td></tr>
<tr><td>לא ניתן להסיר את איש הקשר הראשי האחרון</td><td>מסמנים ראשי אחר תחילה.</td></tr>
<tr><td>ח.פ. יכול להכיל ספרות בלבד</td><td>מוחקים אותיות וסימנים.</td></tr>
</tbody></table></div>
<h3>מסמכים</h3>
<div class="table-wrap"><table><thead><tr><th>הודעה</th><th>מה עושים</th></tr></thead><tbody>
<tr><td>לא ניתן להפיק חשבונית לפני שהופק חוזה</td><td>מפיקים או רושמים חוזה.</td></tr>
<tr><td>לעסקה זו כבר הופקה חשבונית</td><td>חשבונית אחת לעסקה. לתיקון מפיקים זיכוי.</td></tr>
<tr><td>יש כמה תבניות פעילות לסוג מסמך זה</td><td>בוחרים תבנית.</td></tr>
<tr><td>השדה הוא שדה חובה</td><td>משלימים אותו במסך המסמך.</td></tr>
<tr><td>המסמך נמצא כרגע בתהליך שליחה</td><td>ממתינים רגע ומרעננים. לא שולחים שוב.</td></tr>
<tr><td>תאריך המסמך לא יכול להיות עתידי</td><td>בוחרים את היום או תאריך קודם.</td></tr>
<tr><td>המסמך נשלח, אך שליחת המייל דרך Smove נכשלה</td><td>בודקים את הסיבה ביומן הפעילות. אפשר לשלוח <bdi>PDF</bdi> בעצמכם.</td></tr>
</tbody></table></div>
<h3>תשלומים</h3>
<div class="table-wrap"><table><thead><tr><th>הודעה</th><th>מה עושים</th></tr></thead><tbody>
<tr><td>יש לבחור אמצעי תשלום לפני רישום תשלום</td><td>לוחצים על אחד האמצעים.</td></tr>
<tr><td>הסליקה מול Summit נכשלה</td><td>הכרטיס לא חויב. קוראים את הסיבה ומנסים כרטיס אחר.</td></tr>
<tr><td>לעסקה זו כבר נרשמה הוראת קבע</td><td>לא מקימים שנייה, כדי לא לחייב פעמיים.</td></tr>
<tr><td>המנוי של העסקה אינו פעיל</td><td>גובים יתרה באמצעי אחר.</td></tr>
<tr><td>לא ניתן להפיק קבלה עבור צ'ק שטרם נפרע</td><td>מסמנים כנפרע תחילה.</td></tr>
<tr><td>כבר הופקה קבלה עבור תשלום זה</td><td>אין צורך בפעולה.</td></tr>
</tbody></table></div>
<h3>חומרים, דיוור וקבצים</h3>
<div class="table-wrap"><table><thead><tr><th>הודעה</th><th>מה עושים</th></tr></thead><tbody>
<tr><td>ניתן לשלוח חומרים רק אחרי חתימה על חוזה העסקה</td><td>מבקשים חתימה או מסמנים כנחתם.</td></tr>
<tr><td>יש לצרף לפחות קובץ אחד או קישור אחד</td><td>מצרפים.</td></tr>
<tr><td>לא נבחרה רשימת תפוצה</td><td>מסמנים רשימה.</td></tr>
<tr><td>קובץ גדול מדי — עד 10MB לקובץ</td><td>מקטינים, או סורקים באיכות נמוכה יותר.</td></tr>
</tbody></table></div>
<h3>כשהבעיה לא נפתרת</h3>
<ol class="steps">
<li>מרעננים את הדף ומנסים פעם אחת.</li>
<li>בודקים בפעמון וביומן הפעילות אם יש פירוט.</li>
<li>מצלמים את המסך עם ההודעה, ורושמים את שם הלקוחה, מספר העסקה והשעה.</li>
<li>פונים לתמיכה.</li>
</ol>
<div class="note warn"><strong>לא לוחצים שוב ושוב</strong>בפעולות של חשבונית, סליקה ודיוור בודקים קודם אם הפעולה הראשונה הצליחה.</div>
</section>
</main></div>
@endverbatim
@include('partials.site-credit')
@verbatim
<div id="lightbox" role="dialog" aria-modal="true" aria-label="תמונה מוגדלת"><button type="button" aria-label="סגירה">×</button><div class="big"></div></div>
@endverbatim
{{-- The screens as HTML code, not image files: the owner's internet filter blanks images. --}}
{!! file_get_contents(resource_path('guide/screens.html')) !!}
@verbatim
<script>
(function(){
var $=function(i){return document.getElementById(i)},all=function(s,r){return [].slice.call((r||document).querySelectorAll(s))};
var D=JSON.parse($('screens').textContent);
// Draws a captured screen (real HTML, no pictures) scaled into el.
function draw(el,name){var s=D.s[name],r=s.r||[0,0,s.w,s.h],f=document.createElement('iframe'),k=el.clientWidth/r[2];
 f.setAttribute('sandbox','allow-same-origin');f.setAttribute('scrolling','no');f.tabIndex=-1;f.setAttribute('aria-hidden','true');
 f.style.width=s.w+'px';f.style.height=s.h+'px';f.style.transform='scale('+k+') translate('+-r[0]+'px,'+-r[1]+'px)';
 f.addEventListener('load',function(){try{var w=f.contentWindow;w.scrollTo(s.x,s.y);all('[data-st]',w.document).forEach(function(e){e.scrollTop=e.getAttribute('data-st')})}catch(e){}});
 f.srcdoc='<!DOCTYPE html><html'+s.a+'><head><meta charset="utf-8"><link href="https://fonts.googleapis.com/css2?family=Heebo:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">'+s.c.map(function(i){return '<style>'+D.css[i]+'</style>'}).join('')+'<style>.mobile-topbar-brand svg.kl{width:62px!important;height:26px!important}*{animation:none!important;transition:none!important}html{scrollbar-width:none;scroll-behavior:auto!important}</style></head><body'+s.b+'>'+s.i.replace('\u0001',D.sprite)+'</body></html>';
 el.textContent='';el.appendChild(f)}
function fit(el){var f=el.firstChild;if(!f)return;var s=D.s[el.dataset.s],r=s.r||[0,0,s.w,s.h];f.style.transform='scale('+el.clientWidth/r[2]+') translate('+-r[0]+'px,'+-r[1]+'px)'}
var shots=all('.shot'),so=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){if(!e.target.firstChild)draw(e.target,e.target.dataset.s)}else e.target.textContent=''})},{rootMargin:'1200px 0px'});
shots.forEach(function(s){so.observe(s)});
addEventListener('resize',function(){shots.forEach(fit)});
var lb=$('lightbox'),big=lb.querySelector('.big'),last;
function openLb(el){last=el;var s=D.s[el.dataset.s],r=s.r||[0,0,s.w,s.h];lb.classList.add('open');lb.scrollTop=0;document.body.style.overflow='hidden';
 var avail=lb.clientWidth-32,w=r[2]<500?Math.min(avail,r[2]):Math.max(Math.min(avail,1300,r[2]*1.3),Math.min(920,r[2]));
 big.style.width=w+'px';big.style.height=w*r[3]/r[2]+'px';big.dataset.s=el.dataset.s;draw(big,el.dataset.s);lb.querySelector('button').focus()}
function closeLb(){if(!lb.classList.contains('open'))return;lb.classList.remove('open');big.textContent='';document.body.style.overflow='';if(last)last.focus({preventScroll:true})}
shots.forEach(function(el){el.addEventListener('click',function(){openLb(el)});el.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();openLb(el)}})});
lb.addEventListener('click',closeLb);
var toc=$('toc'),btn=$('tocBtn'),bd=$('backdrop');
function setToc(o){toc.classList.toggle('open',o);bd.classList.toggle('show',o);btn.setAttribute('aria-expanded',o)}
btn.addEventListener('click',function(){setToc(!toc.classList.contains('open'))});bd.addEventListener('click',function(){setToc(false)});
document.addEventListener('keydown',function(e){if(e.key==='Escape'){closeLb();setToc(false)}});
$('openAll').onclick=function(){all('.scn').forEach(function(d){d.open=true})};
$('closeAll').onclick=function(){all('.scn').forEach(function(d){d.open=false})};
// search: chapters' sections, scenarios and table rows
var norm=function(s){return s.replace(/["'׳״”“’]/g,'').replace(/\s+/g,' ').trim().toLowerCase()},idx=[];
all('.chapter').forEach(function(c){var ch=c.querySelector('h2').lastChild.textContent,cur=null;
 [].slice.call(c.children).forEach(function(el){
  if(el.tagName==='H2'){cur={el:c,t:ch,ch:'',x:''};idx.push(cur)}
  else if(el.tagName==='H3'){cur={el:el,t:el.textContent,ch:ch,x:''};idx.push(cur)}
  else if(el.classList.contains('scn'))idx.push({el:el,t:el.querySelector('summary').textContent,ch:ch,x:el.textContent});
  else cur.x+=' '+el.textContent});});
idx.forEach(function(i){i.nt=norm(i.t);i.nx=norm(i.t+' '+i.x)});
function go(el){if(el.tagName==='DETAILS')el.open=true;setToc(false);el.scrollIntoView();}
$('q').addEventListener('input',function(){var w=norm(this.value).split(' ').filter(Boolean),r=$('results');r.textContent='';
 $('chapters').hidden=!!w.length;if(!w.length){$('hits').textContent='';return}
 var f=idx.filter(function(i){return w.every(function(k){return i.nx.indexOf(k)>-1})}).map(function(i){return{i:i,s:w.filter(function(k){return i.nt.indexOf(k)>-1}).length}}).sort(function(a,b){return b.s-a.s});
 $('hits').textContent=f.length?(f.length===1?'תוצאה אחת':f.length+' תוצאות'):'לא נמצא. נסו מילה אחרת או קצרה יותר.';
 f.slice(0,25).forEach(function(o){var l=document.createElement('li'),a=document.createElement('a'),s=document.createElement('small');a.href='#'+(o.i.el.id||o.i.el.closest('.chapter').id);a.textContent=o.i.t;s.textContent=o.i.ch;a.appendChild(s);a.addEventListener('click',function(e){e.preventDefault();go(o.i.el)});l.appendChild(a);r.appendChild(l)})});
var links={};all('#chapters a').forEach(function(a){links[a.getAttribute('href').slice(1)]=a;a.addEventListener('click',function(){setToc(false)})});
if('IntersectionObserver' in window){var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){Object.keys(links).forEach(function(k){links[k].classList.toggle('active',k===e.target.id)})}})},{rootMargin:'-20% 0px -70% 0px'});all('.chapter').forEach(function(s){io.observe(s)})}
})();
</script>
</body>
</html>
@endverbatim
