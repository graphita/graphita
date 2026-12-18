# Contribution Guide

[[toc]]

## Introduction

Bug reports, fixes, documentation improvements, and new ideas are all welcome. This page explains how to set up the project, run the tests, and work on the documentation you are reading.

## Reporting Bugs

Open an issue on [GitHub](https://github.com/graphita/graphita/issues). The most useful reports include the Graphita and PHP versions, a short script that reproduces the problem, and what you expected to happen instead. A failing test is the best bug report of all.

## Setting Up

Fork and clone the repository, then install the PHP dependencies:

```bash
git clone https://github.com/<your-username>/graphita.git
cd graphita
composer install
```

## Running the Tests

Graphita uses PHPUnit. Run the whole suite from the project root:

```bash
vendor/bin/phpunit
```

Every pull request runs the suite on PHP 7.4, 8.0, 8.1, 8.2, 8.3, and 8.4, so please do not use syntax or functions newer than PHP 7.4 in `src/`. That means no `match` expressions, no named arguments, no constructor promotion, no nullsafe operator, and no `str_contains()`.

When you fix a bug or add a feature, add a test for it under `tests/`, next to the tests of the class you changed.

## Coding Guidelines

- Follow the style of the surrounding code: PSR-12, typed properties, and typed signatures.
- Keep the public API stable within a major version. A change that alters a signature, a return type, or an observable result needs a new major version and is best discussed in an issue first.
- Document behaviour changes in `CHANGELOG.md`.
- Result order matters to people who cache and compare results. If a change alters the order of `getResults()`, call that out explicitly.

## Working on the Documentation

The documentation is a [VitePress](https://vitepress.dev) site in the `docs/` directory. Install its dependencies once:

```bash
npm install
```

Then start the development server, which reloads as you edit:

```bash
npm run docs:dev
```

Before you open a pull request, make sure the site builds. VitePress fails the build on dead links, which makes this a quick way to catch typos in page references:

```bash
npm run docs:build
```

### Writing Style

Pages follow a consistent shape: a title, a short table of contents (`[[toc]]`), an **Introduction**, the topic broken into sections, and, for reference pages, an **Available Methods** section with one `###` heading per method. Use the second person, keep paragraphs short, and put a small, complete example right after the sentence that introduces each idea.

Every example should run as written. Check that it prints what the comments claim before you submit it.

## Pull Requests

1. Create a topic branch from `main`.
2. Make your change, with tests and documentation.
3. Run `vendor/bin/phpunit`, and `npm run docs:build` if you touched the docs.
4. Open a pull request that explains what changed and why.

## License

By contributing, you agree that your contributions are licensed under the MIT License, the same as the rest of the project.
