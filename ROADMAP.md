# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, `Settings`, `Signups`, `Form\Handler`, `Form\Guard` (F3), with PHPUnit on the guard and the table. Milestone 2: `Form\Renderer` (F1, F2). Milestone 3: `StockWatcher`, `Mail\BackInStockEmail`, `Jobs` (F4, F5). Milestone 4: `Privacy` (F7), `Admin\Screen`, `Status`, `Cli` (F6, F8).

**Then: v0.2** (the **v0.2** rows of SPEC §4 and the v0.2 scope and flows F10 to F13 in SPEC §7 and §8). v0.2 issues do not wait for the v0.1 release; they wait only for the v0.1 code they build on (Mike, 2026-12-25).

**v0.2 build order:** Milestone 5: `Form\Renderer` and `Form\Handler` for other product types (F11), because F10 uses the same list. Milestone 6: `Form\Grouped` (F10). Milestone 7: `FairShare`, the `fair_sending` setting and the change to `StockWatcher` (F12). Milestone 8: the views in `Admin\Products` and `Admin\Screen` (F13), after F12 so "fewer units than rows" has its meaning.

**Then: v0.3** (banked, `priority:3`, factory#1218): the estimate arrival message, one "Expected back" line per product and variation shown while sold out (F14; SPEC §7, §8, §9, §14, §15 question 9). Built after v0.2; the planner files its issues from SPEC.

**Held for Mike's decision, not scheduled:** webhooks, quantity field, double opt-in (see the PR that added v0.2). Open questions 6 and 7 in SPEC §15.

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
