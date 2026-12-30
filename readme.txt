=== AI Provider for Azure AI Foundry ===
Contributors: PerS
Tags: ai, azure, foundry, ai-provider, connector
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to Azure AI Foundry for text generation, image generation, embeddings, and more.

== Description ==

AI Provider for Azure AI Foundry registers an AI provider with the WordPress 7.0 AI Client, enabling text generation, image generation, embeddings, and text-to-speech via the [Azure AI Foundry Model Inference API](https://learn.microsoft.com/en-us/rest/api/aifoundry/modelinference/).

= Features =

* **AI Client integration** — usable via `wp_ai_client_prompt()` and the Settings → Connectors page.
* **OpenAI-compatible** — uses the Azure AI Foundry `/chat/completions` endpoint.
* **Capability detection** — auto-detects deployed models and capabilities (text generation, chat history, image generation, embeddings, text-to-speech) from Azure's list of deployments.
* **Multiple endpoint types** — supports Azure AI Services, Azure OpenAI, and Cognitive Services endpoints.
* **Auto-detection** — gets all usable deployments from Azure, and shows which ones it leaves out. No manual model name or API version configuration needed.
* **Default models** — choose the default text and image model when you have several.
* **Custom authentication** — sends the `api-key` header required by Azure.
* **Endpoint validation** — validates Azure endpoint URLs with inline error messages.
* **Environment variable fallback** — every setting can be overridden via environment variables or `wp-config.php` constants.
* **Connectors page UI** — custom connector with fields for API key and endpoint URL. Detected deployments and capabilities displayed as read-only chips.

= Requirements =

* WordPress 7.0 or later
* PHP 8.3+
* An Azure AI Foundry resource with a deployed model

= Documentation =

* [Building an AI Provider Plugin for WordPress 7](https://github.com/soderlind/ai-provider-for-azure-ai-foundry/blob/main/docs/how-to-add-ai-provider.md), a deep-dive into provider registration, settings, authentication, and the Connectors page UI.

== Installation ==

= From WordPress.org =

1. Go to **Plugins → Add New** in your WordPress admin.
2. Search for "AI Provider for Azure AI Foundry".
3. Click **Install Now**, then **Activate**.

= Manual Installation =

1. Download the plugin from WordPress.org.
2. Upload the `ai-provider-for-azure-ai-foundry` folder to `/wp-content/plugins/`.
3. Activate the plugin through the **Plugins** menu.

= Configuration =

1. Go to **Settings → Connectors**.
2. Find "Azure AI Foundry" and click **Set Up**.
3. Enter your API Key and Endpoint URL.
4. Click **Connect & Detect** — the plugin gets your deployments from Azure and saves the configuration automatically.

== Frequently Asked Questions ==

= Where do I get an API key? =

Sign in to [Azure AI Foundry](https://ai.azure.com/) and create or select a project. Deploy a model and copy the API key from the endpoint details.

= What is the Endpoint URL? =

The plugin supports three Azure endpoint types:

* `https://{resource}.services.ai.azure.com/api/projects/PROJECT-NAME` (Azure AI Services)
* `https://{resource}.openai.azure.com` (Azure OpenAI)
* `https://{resource}.cognitiveservices.azure.com` (Cognitive Services)

You can find your endpoint in the Azure AI Foundry portal under your model deployment.

= Do I need to specify a model name? =

No. The plugin gets your deployments from Azure. Retired models and models the plugin can't use are left out. Model names and capabilities are saved automatically when you click "Connect & Detect".

= Can I configure settings without the admin UI? =

Yes. Set any of these environment variables or define them as constants in `wp-config.php`:

* `AZURE_AI_FOUNDRY_API_KEY`
* `AZURE_AI_FOUNDRY_ENDPOINT`
* `AZURE_AI_FOUNDRY_MODEL` (comma-separated deployment names; write `name=model` if the name differs from the model)
* `AZURE_AI_FOUNDRY_CAPABILITIES` (comma-separated, e.g. `text_generation,chat_history`)

= What capabilities are supported? =

The plugin supports five capabilities: `text_generation`, `chat_history`, `image_generation`, `embedding_generation`, and `text_to_speech_conversion`. By default, `text_generation` and `chat_history` are enabled. Use "Connect & Detect" to discover capabilities automatically.

= What API version is used? =

The plugin uses `2025-04-01-preview` for the Azure OpenAI surface. This is hardcoded and not user-configurable.

== Screenshots ==

1. Azure AI Foundry Connector in the WordPress admin Connectors page, showing detected deployments and capabilities.

== Changelog ==

= 1.3.0 =
* Connect & Detect gets the list of deployments from Azure, so it also finds newer models, embeddings and deployments with their own names. It shows which ones it leaves out.
* All text and image deployments are available in WordPress. Choose the default text and image model on the Connectors page.
* A deployment can be saved as `name=model`, e.g. `pictures=gpt-image-2.6-flare`, also in `AZURE_AI_FOUNDRY_MODEL`.
* Fixed: prompts with temperature, top_p or a token limit work with models that reason before they answer, such as GPT-5 and GPT-6.
* Fixed: embeddings use a real deployment, not a made-up name.
* Tested up to WordPress 7.2.

= 1.2.7 =
* Fixed: images can be made in landscape, portrait or square, or with an aspect ratio. Before, such prompts failed with "No models found". Works for deployments whose name starts with `gpt-image` or `dall-e-3`; `dall-e-2` supports only square.
* Fixed: prompts with a JSON schema work. Before, Azure rejected them because the schema had no name.
* Fixed: Connect & Detect leaves out image and speech models that Azure has retired.

= 1.2.6 =
* Fixed: the WordPress.org package was missing `build/connectors.js`, so the connector settings screen could not load.
* Removed development files from the WordPress.org package (`.git`, `docs`, `README.md`, `CHANGELOG.md`, `.wordpress-org`).
* Removed `.wordpress-org` assets and JavaScript source files from the GitHub release ZIP.

= 1.2.5 =
* Tested up to WordPress 7.1.
* Added developer guide for using `wp_ai_client_prompt()` with Azure AI Foundry.

= 1.2.4 =
* Update npm development dependencies and resolve npm audit findings.

= 1.2.3 =
* Fix AI plugin connector detection on WordPress 7.0 RC3 by pointing the hidden sentinel connector at its synced setting.

= 1.2.2 =
* Added `wpai_preferred_text_models` filter to prepend Azure text-generation models to the AI plugin preferred list.

= 1.2.1 =
* Fixed PHP syntax compatibility with WordPress.org SVN linter (removed typed constants).
* Added PHPUnit tests with Brain Monkey.

= 1.2.0 =
* Added plugin icon for WordPress.org.
* Updated installation instructions for WordPress.org plugin directory.

= 1.1.1 =
* Renamed plugin from "Azure AI Foundry Connector" to "AI Provider for Azure AI Foundry" to avoid confusion with official Microsoft products.
* Fixed GitHub Actions release workflow content-length mismatch error.

= 1.1.0 =
* Renamed main plugin file to `ai-provider-for-azure-ai-foundry.php` to comply with WordPress plugin naming guidelines.
* Changed text domain to `ai-provider-for-azure-ai-foundry`.
* GitHub release artifact renamed to `ai-provider-for-azure-ai-foundry.zip`.
* Added internationalization (i18n) support with npm scripts for generating translation files.
* Added Norwegian Bokmål (nb_NO) translation.
* Added `.distignore` file to exclude development files from distribution packages.
* Removed GitHub Updater support to comply with WordPress plugin naming guidelines.

= 1.0.0 =
* Added embedding generation model — supports text-embedding-ada-002, text-embedding-3-small/large deployments.
* Added text-to-speech model — supports tts-1 and tts-1-hd deployments.
* Auto-detection now resolves separate deployment names for text, image, embedding, and TTS models.
* Added audio input modality for text generation models (vision + audio support).
* Added topK supported option for text generation models.
* Added AI client conflict detection — warns when the "AI Experiments" plugin overrides the built-in AI client.
* Fixed TTS response parsing — uses raw body instead of JSON-decoded data to correctly capture audio binary output.

= 0.3.3 =
* Fixed the Connect & Detect flow so it saves the API key and endpoint before deployment detection.
* Fixed WordPress AI plugin compatibility so configured Azure AI Foundry credentials are recognized as a valid AI Connector.

= 0.3.2 =
* Escaped output in exception message (WordPress Plugin Check compliance).
* Added direct file access protection to autoload.php and ConnectorSettings.php.

= 0.3.1 =
* Fixed connector description to list all supported capabilities instead of only text generation.

= 0.3.0 =
* Simplified settings to API Key and Endpoint URL only — model names and capabilities are auto-detected.
* "Connect & Detect" probes deployments via POST and saves detected configuration directly.
* Detects all deployed models (text and image), not just the first match.
* Added candidateCount support for title generation.
* Removed API Version and Model Name input fields.
* Removed capability checkboxes (auto-detected as read-only chips).

= 0.2.0 =
* Capabilities setting with 5 options: text generation, chat history, image generation, embedding generation, text-to-speech.
* "Detect from Endpoint" button auto-detects capabilities from Azure endpoint.
* Endpoint URL validation with inline error message.
* Capabilities displayed as read-only chips.
* Save Settings button shows loading spinner and success/error feedback.

= 0.1.0 =
* Initial release.
* AI Client provider for Azure AI Foundry Model Inference API.
* Text generation via OpenAI-compatible chat/completions endpoint.
* Auto-detection of deployed model via /info endpoint.
* Custom api-key header authentication.
* Connectors page UI with API key, endpoint, model name, and API version fields.
* Environment variable and wp-config.php constant fallbacks.
* API key masking in REST API responses.
