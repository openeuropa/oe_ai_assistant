# OpenEuropa AI Editorial Assistant

Drupal 11 module that embeds an AI-powered editorial assistant into the CMS back-office. Provides a plugin-based
architecture for AI features including content drafting, schema extraction, and streaming chat powered by
Drupal AI.

## Requirements

- Drupal 11
- PHP 8.3+
- [AI module](https://www.drupal.org/project/ai) (^1.3)
- Content Moderation (core)
- [Document Loader](https://www.drupal.org/project/document_loader) (^2.0)
- [State Machine](https://www.drupal.org/project/state_machine) (^1.14)
- An [Apache Tika](https://tika.apache.org/) server for document text extraction

## Installation

Install via Composer:

```bash
composer require openeuropa/oe_ai_assistant
drush en oe_ai_assistant
```

A plain `composer require` gets git source only. The `react-app` library's JS/CSS
is built from `app/` into `dist/`, which is gitignored and not committed. It won't
exist until you also build the app yourself or pull the pre-built release artifact:

- **For local/DDEV development**, use `ddev build-app` / `npm run build` as described
  in [React app](#react-app) below -- no extra setup needed.
- **For production**, require
  [`openeuropa/composer-artifacts`](https://github.com/openeuropa/composer-artifacts)
  in the consuming site and map the release zip published for each tagged version:

  ```json
  "require": {
      "openeuropa/composer-artifacts": "^2",
      "openeuropa/oe_ai_assistant": "^1.0"
  },
  "extra": {
      "artifacts": {
          "openeuropa/oe_ai_assistant": {
              "dist": {
                  "url": "https://github.com/{name}/releases/download/{pretty-version}/{project-name}-{pretty-version}.zip",
                  "type": "zip"
              }
          }
      }
  }
  ```

## Features

- **Plugin system** -- extensible architecture for AI-powered editorial tools
- **Content drafting** -- AI-assisted content creation with structured field output
- **AI Drafting Templates** -- config entities defining field structure, per-slot prompts, and default values for
  each content type; managed at `/admin/config/ai-editorial/templates` with two-level validation (structural +
  Drupal field definitions)
- **Schema extraction** -- generates content type schemas (data and form-aware modes) for LLM consumption
- **Field mapping** -- maps AI-drafted fields to Drupal entities, including paragraphs
- **SSE streaming** -- real-time streaming of AI responses via Symfony `EventStreamResponse` using the
  Vercel AI SDK UI Message Stream Protocol v1
- **Request validation** -- validates API requests against OpenAPI schemas

### Bundled plugins

| Plugin | ID | Description |
|--------|----|-------------|
| Drafting | `drafting` | AI-powered content drafting with streaming chat and tool calls |
| Echo | `echo` | Development plugin that echoes input as a word-by-word SSE stream |
| Notes | `notes` | Development plugin with CRUD operations via State API |

### API endpoints

| Route | Method | Description |
|-------|--------|-------------|
| `/api/ai/plugins/{plugin_id}/{action}` | POST | Dispatch plugin actions |
| `/node/{node}/ai-assistant` | GET | AI Assistant tab on node pages |

## Architecture

A chat turn is one run of the `editorial` agent. The agent calls a drafting tool, whose work is a workflow:
`drafting_draft_content` runs `draft_content`, which writes a new draft, and `drafting_amend_draft` runs
`amend_content`, which writes the next minor version of a stored draft. `WorkflowToolNode` runs that workflow in
place of executing the tool, forwards what the run reports into the stream of the turn, and settles the call with
its result. The turn then carries on to the inference that reports the draft. Both workflows run `draft_group`
once per field group they write, to draft and validate the fields of that group. In the diagram, rounded boxes
are agents, rectangles are workflow nodes, orange is the streaming path and grey is stored state.

```mermaid
flowchart LR
  B["Browser (assistant-ui)"]
  DP["DraftingPlugin::chat()<br/>withChannel(SseChannel), 409 while a turn runs"]
  B -- "POST /chat" --> DP

  subgraph ET["editorial agent, one run per turn"]
    direction TB
    AS["AgentStartNode"]
    CN["ChatNode<br/>Neuron's own"]
    TN["WorkflowToolNode<br/>runs the tool's workflow, settles the batch"]
    AE(("AgentEndNode"))

    AS -- "AIInferenceEvent" --> CN
    CN -- "ToolCallEvent" --> TN
    CN -- "AgentOutputEvent" --> AE
    TN -- "AIInferenceEvent" --> CN
  end

  subgraph DC["draft_content workflow, one run per call"]
    direction TB
    DCN["DraftContentNode<br/>groups, assemble, store"]
  end

  subgraph AC["amend_content workflow, one run per call"]
    direction TB
    ACN["AmendContentNode<br/>named groups, seed, store next minor"]
  end

  subgraph DG["draft_group workflow xN, one run per field group"]
    direction TB
    DR(["Draft<br/>GroupDrafterNeuronAgent"])
    VA["Validate<br/>closed group schema"]
    RE["Retry<br/>throws after 5 attempts"]
    DR -- "DraftedEvent" --> VA
    VA -- "SchemaViolationEvent" --> RE
    RE -- "DraftRequestEvent + violations" --> DR
  end

  DT[("drafts.session_{id}<br/>stored draft")]

  subgraph SS["streaming"]
    direction TB
    AD["PatchedVercelAIAdapter"]
    CH["SseChannel<br/>one per request"]
    RS["SseResponse"]
    AD -- "ProtocolEvent" --> CH
    CH -- "SSE frames" --> RS
  end

  DP -- "chat(UserMessage, stream)" --> AS
  TN == "events() per call" ==> DCN
  TN == "events() per call" ==> ACN
  DCN == "run() per group" ==> DR
  ACN == "run() per named group" ==> DR
  VA == "valid: StopEvent, fields" ==> DCN
  VA == "valid: StopEvent, fields" ==> ACN
  DCN -- "append(draft JSON)" --> DT
  ACN -- "append(draft JSON)" --> DT
  DCN -. "result: Draft N.0" .-> TN
  ACN -. "result: Draft N.M" .-> TN
  ET -. "yield: agent chunks, data-draft-*, data-amend-*, data-workflow-activity" .-> AD
  RS -. "text/event-stream" .-> B

  class DR agent
  class DP,AS,CN,TN,DCN,ACN,VA,RE node
  class B,AD,CH,RS stream
  class DT,AE store
  style ET stroke-width:3px
  style DG stroke-width:3px
```

## Development

The module uses [DDEV](https://ddev.com/) with the
[ddev-drupal-contrib](https://github.com/ddev/ddev-drupal-contrib) addon for local development. The module root is
the repository root -- no nested project structure needed.

### First-time setup

```bash
ddev add-on get ddev/ddev-drupal-contrib
ddev start
ddev rebuild
```

### AI provider API key

Copy the environment template and add your API key:

```bash
cp .ddev/.env.dist .ddev/.env
```

Edit `.ddev/.env` and set `KEY_AI_GPT_AT_EC` to your GPT@EC API key, then restart:

```bash
ddev restart
```

GPT@EC is the default Drupal provider. You can adjust it with
`AI_PROVIDER`, `AI_MODEL`, and `AI_EMBED_MODEL` in `.ddev/.env`.

This DDEV key is needed for the Drupal-backed integration flow. The standalone
React app mock workflow does not require provider credentials.

### DDEV commands

| Command | Description |
|---------|-------------|
| `ddev rebuild` | Full rebuild: composer install, symlink, build app, install site |
| `ddev install` | Reinstall the Drupal site (fast, no composer or build) |
| `ddev build-app` | Build the React app production bundle |
| `ddev phpunit tests/src/ExistingSite/` | Run ExistingSite tests |
| `ddev phpcs` | Run PHP CodeSniffer with Drupal standards |
| `ddev dev-tag` | Print a dev release tag inferred from the current branch |

### Releases

Pushing a tag matching `MAJOR.MINOR.PATCH` triggers the release workflow, which
builds the React app and publishes a zip with `dist/` as a GitHub release asset.

For testing a branch, use a dev tag: `0.TICKET.YYYYMMDDHHMM`, for example
`0.5001.202609111602`. Generate one with:

```bash
ddev dev-tag
```

The ticket number is inferred from the branch name (`OEL-1234`, `OEL-1234_foo`,
`OEL-1234-foo`). If none is found, the tag falls back to `0.0.YYYYMMDDHHMM`.
Then tag and push:

```bash
git tag "$(ddev dev-tag)" && git push origin --tags
```

### Document extraction

Session documents are turned into text and summarised so the drafting prompts
can use them. The pipeline runs server-side on the document media entity:

- An Apache Tika server extracts the text through the
  [Document Loader Tika](https://www.drupal.org/project/document_loader_tika)
  module (a Document Loader plugin). In DDEV it runs as the `tika` service
  from `.ddev/docker-compose.tika.yaml`, reachable from the web container at
  `http://tika:9998`. `web/sites/default/settings.ai.php` sets the extraction
  mode, that URL and the path of the Tika app JAR shipped in the web image, so
  switching mode in that live copy and running `ddev drush cr` tests either
  source. `ddev install` seeds it from `.ddev/settings.ai.php`, which is where
  the default belongs. Check the server with
  `ddev exec curl http://tika:9998/version`. The module itself ships no
  URL, so other environments set it in `settings.php`:

  ```php
  $config['document_loader_tika.settings']['url'] = 'http://tika.internal:9998';
  ```

- The default chat provider writes a brief summary of the extracted text.
- A `state_machine` workflow (`oe_ai_document_extraction`) tracks each
  document: scheduled, extracting, extracted, summarizing, done, error. The
  media form shows the state and only offers the transitions valid from it.
- The app triggers processing right after an upload and polls the status
  until it settles. Cron picks up scheduled documents and reclaims runs stuck
  for more than ten minutes, five per run.

### Site credentials

After installation, log in at the DDEV URL with:
- **Username:** admin
- **Password:** admin

### Test module

The `oe_ai_assistant_test` module (in `tests/modules/`) provides test content types for development:

- **oe_news** -- news content type with text, date, select, inline entity, and paragraph fields
- **oe_contact** -- contact content type for inline entity reference testing
- **text_block** / **quote_block** -- paragraph types for paragraph field testing

It also configures GPT@EC as the default LLM provider and sets up the API key via the Key module.

### Running tests

Tests use [Drupal Test Traits](https://github.com/weitzman/drupal-test-traits) (ExistingSite pattern) and run
inside the DDEV container against a live Drupal site:

```bash
ddev phpunit tests/src/ExistingSite/
```

### React app

The React frontend lives in `app/` and produces an IIFE bundle consumed by the Drupal module. The Drupal library
definition points directly to the module root's `dist/`.

```bash
cd app
npm install
npm run dev          # Vite + Express mock API (standalone, no Drupal or API key needed)
npm run dev:integration # Vite + Express API with real Mistral drafting
npm run build        # Production IIFE bundle -> dist/ (module root)
npm run lint         # Biome check
npm run typecheck    # TypeScript strict
npm run test:e2e     # Playwright end-to-end tests
npm run api:generate # Regenerate types from OpenAPI spec
```

For `npm run dev:integration`, copy `app/.env.dist` to `app/.env` and set
`MISTRAL_API_KEY`. The default `npm run dev` path stays fixture-backed
and deterministic so frontend work does not depend on live provider access.

Or build via DDEV:

```bash
ddev build-app
```

### Coding standards

```bash
ddev phpcs
ddev phpcbf    # Auto-fix violations
```

### Logging provider requests

Every request the module sends to the AI provider can be written to disk, to inspect a payload or hand it to the
provider maintainer. The switch is in `.ddev/settings.ai.php`, off by default. Turn it on in the live copy,
`web/sites/default/settings.ai.php`, and run `drush cr`:

```php
$settings['oe_ai_assistant_log_requests'] = TRUE;
```

Each request lands in its own file under `private://ai-calls`, named after the moment it was sent and the host it
went to, for example `2026-10-09_12-03-56.530922_api.tech.ec.europa.eu.http`. A file holds the request line, the
headers and the body, so it can be replayed as is. Credentials are written as `[redacted]`, and a JSON body is
indented for reading, which makes it longer than the `Content-Length` header reports.

While the setting is on, every outgoing HTTP request is logged, not only the provider ones. Turn it off once the
payload is captured.

## Patches

This module patches `drupal/ai` via `cweagans/composer-patches`. Each patch is declared
with an absolute URL pinned to a commit in this repository, so it is applied automatically on projects that
enable patches from dependencies.

With `cweagans/composer-patches` v1, dependency patches are only applied if the root `composer.json` sets
`"enable-patching": true`.
