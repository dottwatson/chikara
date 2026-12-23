---
name: chikara-package
description: Changes the Chikara package source, tests, stubs, installer, ACL adapters, Boost skills, and user-manual. Use when the task modifies dottwatson/chikara itself, including src, stubs, tests, resources/boost/skills, or user-manual pages.
license: MIT
metadata:
  author: dottwatson
---

# Chikara package

Use this skill when changing the Chikara package. For application screens, models, and `app/Acl/AclAdapter.php`, use the `chikara-development` skill.

## Source of truth

1. Open [the manual map](references/manual.md) and read the matching `user-manual/` page before changing public behavior.
2. If package code and `user-manual/` disagree, follow the code, then update the manual.
3. Do not use `manual/` or `docs/` as the source for this work.
4. Do not invent APIs, options, signatures, or behaviors that are absent from the manual and the code.

## Package layout

- `src/` service provider, commands, HTTP, ACL, attachments, embeds
- `stubs/` installer and scaffolder templates
- `resources/` Blade, frontend sources, Boost skills
- `user-manual/` public documentation served by `chikara:man`
- `resources/boost/skills/` canonical Agent Skills copied to IDE directories

## Change workflow

1. Read the matching manual page.
2. Change the smallest package surface that owns the behavior.
3. Add or update a PHPUnit test for each changed decision.
4. Run the narrowest package tests from the package checkout: `vendor/bin/phpunit`.
5. Update `user-manual/` and the Boost skills when a public behavior changed.
6. Keep every discovery copy of a skill identical to `resources/boost/skills/`.

## ACL and install rules that tests must keep

- Adapters answer one role, one permission, and superadmin. Missing grants return `false` and do not throw.
- Built-in adapters deny superadmin. The application adapter decides the bypass.
- Install writes `app/Acl/AclAdapter.php` with `superadmin()` returning `true`.
- Install writes `bootstrap/chikara-entities.php` with an empty `return [];` when that file is absent.
- `chikara:doctor` reports an adapter that accepts ten random users as superadmin.
- Interactive install can migrate and create the first user. `--no-interaction` skips those prompts. A real install then runs doctor.
- Install copies the Laravel AI conversation migrations, which `laravel/ai` does not load, and treats `agent_conversations` and `agent_conversation_messages` as required tables.

## Finish the change

- [ ] Package tests for the changed behavior pass.
- [ ] `user-manual/` matches the public behavior.
- [ ] Boost skills and their discovery copies match the manual.
- [ ] Skill `name` matches the parent directory and the frontmatter has `description`.
