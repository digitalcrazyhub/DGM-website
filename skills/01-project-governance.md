# Skill 01 — Project Governance & Workflow Control

> **Applies To:** Every task, prompt, and milestone in `C:\xampp\htdocs\dgm\`  
> **Project:** DGM Facility Services (Doorstep General Maintenance) · Chennai, Tamil Nadu

---

## 1. Skill Purpose

Enforce disciplined, documentation-first, approval-gated software engineering across the entire DGM Facility Services website lifecycle so approved architecture, visual identity, business facts, and the nine-service catalogue never drift across staged prompts.

---

## 2. When to Use This Skill

- **Always — at the start and end of EVERY prompt** (scaffolding, components, pages, backend APIs, database, SEO, assets, testing, and deployment).
- Whenever scoping a new phase, inspecting existing files before modification, or preparing an approval gate report.

---

## 3. Required Reference Documentation

- [`../README.md`](../README.md) — Approved stack, architecture overview, development sequence
- [`README.md`](README.md) — Engineering skills index and verified project baseline
- [`../backend/README.md`](../backend/README.md) — Private PHP backend, database, mail, and deployment architecture
- [`04-component-architecture.md`](04-component-architecture.md) — Existing flat-root and build-time source-of-truth rules

---

## 4. Mandatory Rules

1. **Use the DGM Project Root:** The active application is the workspace root (`C:\xampp\htdocs\dgm\`). The outer React/AI Studio shell was removed; do not restore its package, TypeScript, Tailwind, or Vite configuration.
2. **Documentation-First & Single Source of Truth:** Never invent business facts, change the approved technology stack, or override Architecture Decision Records (`ADR-01`–`ADR-08`) without explicit written user authorization.
3. **Zero Unapproved Frameworks or Dependencies:** Use HTML5, CSS3, Vanilla JS (ES modules), Lucide Icons, Core PHP 8.4, MySQL + PDO, and Fetch API + JSON only. Never introduce React, Vue, Angular, Tailwind, Bootstrap, or jQuery.
4. **Exact Nine-Service Catalogue:** Maintain exact names and slugs for all 9 approved services (**Electrical Services, Plumbing Services, AC Services, Deep Cleaning, Pest Control Services, Painting Services, Carpentry Services, Structural Repairs, Waterproofing Services**). Never add, omit, or rename any service.
5. **Inspect Before Modifying:** Always inspect existing files and directory state before creating or editing files. Never blindly overwrite completed work.
6. **Build One Unit / One Page at a Time:** Follow staged prompting strictly—never jump ahead into subsequent phases or batch multiple public pages unless explicitly authorized.
7. **Token-Efficient Execution:** Read only the docs and skills directly relevant to the active prompt; make surgical edits to existing code rather than rewriting stable files from scratch.
8. **Honest Environment Reporting:** Report static PHP CLI checks separately from live Apache, MySQL, and SMTP verification. Do not claim XAMPP or a configured database was tested unless it was actually run.
9. **Respect Approval Gates:** Present a clear verification report and stop before starting unrelated or approval-gated work. Do not claim a missing phase document or workflow exists.

---

## 5. Step-by-Step Working Procedure

1. **Check Active Scope:** Use the current prompt and the verified project baseline to confirm the requested scope and strict boundaries.
2. **Load Required Skills & Docs:** Open `README.md` in `skills/` and read every skill file assigned to the current task type before touching any code.
3. **Inspect Target Paths:** List target directories and inspect any existing files to avoid accidental overwrites or broken dependencies.
4. **Verify Factual Guardrails:** Cross-check business details and service names against the root README and live project files. Do not publish unconfirmed phone numbers, certifications, testimonials, or availability claims.
5. **Execute Strictly Within Scope:** Implement only the exact deliverables authorized in the active prompt.
6. **Run Mandatory Verification:** Execute every verification check runnable in the current environment by following [`11-testing-deployment-maintenance.md`](11-testing-deployment-maintenance.md).
7. **Report Clearly and Stop:** Summarily report completed work, decisions, and any pending runtime checks, and wait for explicit approval before unrelated follow-on work.

---

## 6. Quality Checklist

- [ ] All application source follows the existing flat-root architecture and private-backend boundary.
- [ ] Existing files were inspected before any edits.
- [ ] Zero prohibited frameworks, packages, or unapproved services were introduced.
- [ ] Zero unverified business facts, placeholder phone numbers, or fake testimonials were published.
- [ ] Report clearly separates verified checks from pending local XAMPP checks.

---

## 7. Common Mistakes to Avoid

- Silently editing approved architecture documents instead of reporting a discovered conflict first.
- Starting Prompt `N+1` work (e.g., building Homepage HTML while completing scaffolding) before receiving explicit sign-off.
- Adding temporary dummy phone numbers (`+91 98765 43210`), fake client counts, or placeholder testimonials "to make the layout look full."
- Restoring npm packages, Vite, or frontend frameworks for DGM page assembly.

---

## 8. Approval or Completion Criteria

A phase governed by this skill is complete only when:
1. Every deliverable listed in the active prompt exists and passes all runnable checks.
2. Zero out-of-scope files were modified or created.
3. The verification report accurately states what was checked and what remains unverified.
4. The user has reviewed the report and granted explicit approval to proceed when follow-on work is needed.

---

## 9. Related Skills

- [`./02-ui-ux-design.md`](./02-ui-ux-design.md) — Preserving approved Premium Corporate UI standards
- [`./04-component-architecture.md`](./04-component-architecture.md) — Component reuse and build-time assembly discipline
- [`./11-testing-deployment-maintenance.md`](./11-testing-deployment-maintenance.md) — Honest verification gates and deployment procedures
