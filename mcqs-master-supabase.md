# MCQs Master — Supabase me kya karna hai (Detail Guide)

> Bijli Manager Pro ke **More > MCQs Master** (PCB MCQ Studio) ka saara data —
> sawal (MCQs), chapters, collections, PDF presets, settings, CBT results —
> **Supabase (cloud) pe save hoga**, taaki dusre phone / computer pe bhi mil jaye.
>
> Ye guide bilkul **Study OS wale pattern** pe hai (Study OS ki table `studyos_data`
> aur RPC `studyos_save` jaisi). Bijli ka main data `app_data` table me hai,
> Study OS ka `studyos_data` me hai, aur MCQs Master ka **`mcqs_data`** me hoga —
> **alag table, Bijli ke backup me nahi jata.**
>
> **Login alag se nahi karna hai.** Bijli ka wahi **Sync Key** chalega —
> jis Sync Key se Bijli aur Study OS sync hote hain, usi se MCQs Master bhi sync hoga.

---

## 0. Pehle se kya hai (samajhne ke liye)

| Cheez | Bijli (main) | Study OS | **MCQs Master (naya)** |
|---|---|---|---|
| Table | `app_data` | `studyos_data` | **`mcqs_data`** |
| Save RPC | `app_save` | `studyos_save` | **`mcqs_save`** |
| Data | Bijli ka poora data (JSON) | Study OS ka poora data (JSON) | **MCQ ka poora data (JSON snapshot)** |
| Login | Sync Key | wahi Sync Key | **wahi Sync Key** |

- **Supabase project wahi hai** jo Bijli use karta hai:
  `https://qiaxmsqsvrkpeybropau.supabase.co`
- **Ek user = ek row.** Har user ki sirf ek row hoti hai `mcqs_data` me,
  jisme uska poora MCQ data ek JSON (`data` column) me hota hai.
- **`rev` (revision) number** har save pe +1 hota hai. Ye conflict pakadta hai:
  agar do phone se alag-alag badlav ho, to `rev` match nahi karega aur app
  poochhega — **Load karo ya Overwrite karo**. Bina pooche overwrite nahi hota.

---

## 1. Supabase Dashboard kholo

1. [supabase.com](https://supabase.com) pe jao aur **login** karo.
2. Project chuno — **wahi project jo Bijli Manager use karta hai**
   (URL: `qiaxmsqsvrkpeybropau.supabase.co`).
3. Left menu me **SQL Editor** dabao.
4. **New query** dabao.

---

## 2. Ye SQL chalao (ek baar)

Neeche ka poora SQL **ek saath copy karke** SQL Editor me paste karo aur **Run** dabao.
Ye 4 kaam karta hai: (a) table banata hai, (b) RLS + policies lagata hai,
(c) save karne wala function (RPC) banata hai, (d) us function ko call karne ki permission deta hai.

```sql
-- ============================================================
-- MCQs Master — Cloud Sync (Supabase)
-- Table: mcqs_data  |  RPC: mcqs_save
-- Bijli Manager Pro > More > MCQs Master (PCB MCQ Studio)
-- Study OS ki table (studyos_data) / RPC (studyos_save)
-- ke bilkul same pattern pe hai.
-- ============================================================

-- 1) TABLE: ek user = ek row, poora MCQ data ek JSONB me
create table if not exists public.mcqs_data (
  user_id uuid primary key references auth.users(id) on delete cascade,
  data jsonb not null default '{}'::jsonb,
  rev integer not null default 0,
  updated_at timestamptz not null default now()
);

-- 2) ROW LEVEL SECURITY: har user sirf APNI row dekh / save kar sake
alter table public.mcqs_data enable row level security;

drop policy if exists "mcqs own row read" on public.mcqs_data;
create policy "mcqs own row read" on public.mcqs_data
  for select using (auth.uid() = user_id);

drop policy if exists "mcqs own row insert" on public.mcqs_data;
create policy "mcqs own row insert" on public.mcqs_data
  for insert with check (auth.uid() = user_id);

drop policy if exists "mcqs own row update" on public.mcqs_data;
create policy "mcqs own row update" on public.mcqs_data
  for update using (auth.uid() = user_id) with check (auth.uid() = user_id);

drop policy if exists "mcqs own row delete" on public.mcqs_data;
create policy "mcqs own row delete" on public.mcqs_data
  for delete using (auth.uid() = user_id);

-- 3) RPC: save with optimistic locking (rev check)
--    p_data         = {v:1, d:{...poora MCQ snapshot...}}
--    p_expected_rev = phone ko last pata rev (0 = pehli baar save)
--    Returns: naya rev number.
--    Agar rev match nahi karta to -1 return karta hai (conflict) —
--    app phir Load / Overwrite poochhega, bina pooche overwrite nahi karega.
create or replace function public.mcqs_save(p_data jsonb, p_expected_rev integer)
returns integer
language plpgsql
security definer
as $$
declare
  v_cur integer;
  v_new integer;
begin
  if auth.uid() is null then
    raise exception 'not logged in';
  end if;

  select rev into v_cur from public.mcqs_data where user_id = auth.uid();

  -- Pehli baar save (abhi koi row nahi hai)
  if v_cur is null then
    if p_expected_rev <> 0 then
      return -1;  -- conflict: cloud me pehle se data hai
    end if;
    insert into public.mcqs_data(user_id, data, rev, updated_at)
    values (auth.uid(), p_data, 1, now());
    return 1;
  end if;

  -- Row hai: rev match karna chahiye, warna conflict
  if v_cur <> p_expected_rev then
    return -1;  -- conflict: cloud me naya rev hai
  end if;

  v_new := v_cur + 1;
  update public.mcqs_data
    set data = p_data, rev = v_new, updated_at = now()
    where user_id = auth.uid();
  return v_new;
end;
$$;

-- 4) RPC ko login kiye hue users call kar sakein
grant execute on function public.mcqs_save(jsonb, integer) to authenticated;
```

**Run karne ke baad** neeche "Success. No rows returned" ya aisa message aayega.
Agar koi error aaye to wahi error mujhe bhej dena — main bata dunga kya theek karna hai.

---

## 3. Verify karo (SQL chal gaya ya nahi)

SQL Editor me hi ye do query ek-ek karke chalao:

**Table bani ya nahi:**
```sql
select * from public.mcqs_data;
```
- Pehli baar **koi row nahi** aayegi (empty) — ye sahi hai. Row pehli Save pe banegi.

**RPC bana ya nahi:**
```sql
select proname from pg_proc
where proname = 'mcqs_save';
```
- Result me **`mcqs_save`** dikhna chahiye. Agar dikha, to sab set hai.

**RLS ON hai ya nahi:**
```sql
select tablename, rowsecurity from pg_tables
where tablename = 'mcqs_data';
```
- `rowsecurity` = **`true`** hona chahiye.

---

## 4. App kaise use karegi (flow)

**FULL AUTO SYNC — kuch bhi dabane ki zaroorat nahi (default ON hai):**
- **App khulte hi** cloud check hota hai: agar cloud pe naya data hai aur is phone pe
  koi unsaved badlav nahi hai, to **apne aap load** ho jata hai (bina pooche).
- **Badlav karte hi** (sawal add/edit/delete karne ke ~5 sec baad) **apne aap Save**
  ho jata hai. App band/chhupa karte time bhi Save ho jata hai.
- **Wapas aate hi** (aur har 5 min) cloud dobara check hota hai — dusre phone ka
  badlav apne aap aa jata hai.
- **Edit karte time ya CBT exam chalte time** auto-load ruk jata hai (tumhara
  kaam bigde na) — edit/exam khatam hote hi aa jayega.
- **Sirf ek case me poochhega (conflict):** agar dono phone pe ek saath alag-alag
  badlav ho gaya ho, to app batayega — **Load** (cloud wala lo) ya **Overwrite**
  (phone wala cloud pe daalo) chuno. Bina tumhare bole kuch overwrite nahi hota.
- **Manual buttons bhi hain** (Backup & Restore > Cloud Sync): "Abhi save karo",
  "Abhi load karo", "Overwrite". Aur Auto sync ka checkbox band bhi kar sakte ho
  (band karne par sync ruk jayega).

**Save kaise hota hai (andar ki baat):**
1. App apne IndexedDB se **poora snapshot** banati hai:
   `standards, subjects, chapters, mcqs, collections, collectionItems,
   pdfPresets, exportHistory, appSettings, attachments, migrationMetadata, cbtResults`
   (lagbhag 500KB–1MB — 400+ sawal + solutions + CBT results).
2. App cloud se poochhti hai: "abhi cloud pe `rev` kya hai?"
3. Agar `rev` phone wale `rev` se match karta hai → `mcqs_save` call hoti hai →
   naya `rev` milta hai → "Cloud me save ho gaya ✓" dikhta hai.
4. Agar `rev` match **nahi** karta (matlab dusre phone se badlav hua hai) →
   app **ruk jati hai** aur poochhti hai: **Load karo ya Overwrite karo**.
   Bina tumhare bole kuch overwrite nahi hota.

**Manual Load (⬇ Abhi load karo) dabane par:**
1. Pehle phone ke **abhi wale data ki safety backup** banti hai
   (jaise Restore se pehle banti hai — file download hoti hai).
2. Phir cloud wala data phone me aa jata hai aur app refresh ho jati hai.
   (Auto-load me safety backup download nahi hoti, kyunki auto-load tabhi hota hai
   jab is phone pe koi unsaved badlav nahi hai — kuch khone ka risk nahi.)

**Dusre phone pe:**
1. Dusre phone pe Bijli Manager kholo, **wahi Sync Key** se login karo.
2. More > **MCQs Master** kholo — **kuch dabane ki zaroorat nahi**, naya data
   apne aap aa jayega (app khulte hi).
3. Poora MCQ data (sawal, chapters, CBT results — sab) aa jayega.

---

## 5. Kya-kya save hoga (snapshot me)

| Store | Kya hai |
|---|---|
| `standards`, `subjects` | Std 11 / 12, Physics / Chemistry / Biology |
| `chapters` | 79 chapters |
| `mcqs` | Saare sawal — sample 60 + Mole Concept 209 + Solutions 169 (aur aage jo add honge) |
| `collections`, `collectionItems` | Tumhare banaye hue collections |
| `pdfPresets` | Paper ki settings (font, size, heading) |
| `exportHistory` | Export ka history |
| `appSettings` | App ki settings |
| `cbtResults` | CBT exam ke results (student-wise) |
| `attachments`, `migrationMetadata` | Attachments + migration info |

**Ye Bijli ke backup me nahi jata** — alag table hai, sirf MCQs Master ka data hai.
**Ye Study OS ke data se bhi alag hai** — teeno ka apna-apna table hai.

---

## 6. Agar kuch gadbad ho

| Problem | Matlab | Kya karo |
|---|---|---|
| `not logged in` | Sync Key se login nahi hai | Bijli me Cloud sync (Settings) se Sync Key se login karo, phir dobara try karo |
| Save pe "conflict" / "Load ya Overwrite chuno" | Dusre phone se naya data cloud pe hai | Soch ke chuno: **Load** = cloud wala lo (phone wala safety backup me rahega). **Overwrite** = phone wala cloud pe daalo (cloud wala hat jayega) |
| `mcqs_data does not exist` | SQL nahi chala ya galat project me chalaya | Section 2 ka SQL dobara chalao, sahi project check karo |
| `permission denied` / `42501` | RLS/policy ya grant missing hai | Section 2 ka SQL poora ek saath dobara chalao (policies + grant bhi usi me hain) |
| Load ke baad data purana lag raha hai | Shayad galat Sync Key se login hai | Dono phone pe **wahi Sync Key** honi chahiye — Settings > Cloud sync me check karo |

---

## 7. Checklist (kaam poora hone par)

- [ ] Section 2 ka SQL Supabase SQL Editor me Run kiya — Success aaya
- [ ] `select * from public.mcqs_data;` — table dikhi (empty = sahi)
- [ ] `mcqs_save` RPC dikha (Section 3)
- [ ] `rowsecurity = true` dikha
- [ ] Bijli Manager me `index.html` + `mcqs-master.html` dono saath me rakhe
- [ ] Phone pe: More > MCQs Master khula — kuch dabaye bina "Synced ✓" ya "Cloud me save ho gaya ✓" dikha (auto)
- [ ] Dusre phone pe: wahi Sync Key, MCQs Master khula — data apne aap aa gaya (bina Load dabaye)

---

*File: `mcqs-master-supabase.md` — MCQs Master cloud sync, Supabase guide.*
*Pattern: Study OS (`studyos_data` / `studyos_save`) jaisa. Sync Key: Bijli wala hi.*
