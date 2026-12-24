## Working with AI assistants

This is an [Exora](https://github.com/Ex-Lord-Ryu/Exora-Framework) application (PHP). It looks like Laravel but it is not: do not assume a Laravel class, helper, command, or package exists here.

**Read `docs/06-ai/exora-guide.md` before writing code.** It lists what this installed version really has.

- Talk to the developer in {{ language }}. Text shown to users goes through `__('English text')`, with the translation in `lang/`.
- Code (names, comments, keys) is in English.
- {{ strict }}
- Before changing files run `php exora vibe:checkpoint "short name of the task"`, so the developer can go back.
- After a change run `composer test`, and `php exora docs:check` when documentation changed.

### Never

- Read, print, or commit `.env`, or put a secret or password in code.
- Edit `vendor/`: the framework is updated with Composer.
- Send the contents of the database, logs, or uploaded files anywhere.

### Ask the developer first

- Running a migration that changes or removes data, `migrate:rollback`, or anything on a server.
- Deleting files, or installing a Composer or npm package.
- Turning off validation, CSRF protection, authorization, or a failing test.
