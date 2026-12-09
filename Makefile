PLUGIN_FILE := bulletin-upload-wordpress-plugin.php
PLUGIN_DIR := $(notdir $(CURDIR))
VERSION := $(shell sed -n 's/^[[:space:]]*\* Version:[[:space:]]*//p' $(PLUGIN_FILE) | head -n 1)
ZIP_NAME := church-bulletin-publisher-$(VERSION).zip
ZIP_PATH := ../$(ZIP_NAME)
PARISH_PLUGIN_FILE := parish-forms/parish-forms.php
PARISH_VERSION := $(shell sed -n 's/^[[:space:]]*\* Version:[[:space:]]*//p' $(PARISH_PLUGIN_FILE) | head -n 1)
PARISH_ZIP_NAME := parish-forms-$(PARISH_VERSION).zip
PARISH_ZIP_PATH := ../$(PARISH_ZIP_NAME)

.PHONY: all deps test zip parish-forms plugins test-parish-forms clean info

all: plugins

plugins: zip parish-forms church-site-controls church-plugin-deployer
	@echo
	@echo "Built all four WordPress plugins."

info:
	@echo "Plugin directory: $(PLUGIN_DIR)"
	@echo "Version:          $(VERSION)"
	@echo "Output:           $(ZIP_PATH)"
	@echo "Parish Forms:     $(PARISH_ZIP_PATH)"


test: deps
	@php tests/regression/run.php

deps:
	@command -v composer >/dev/null 2>&1 || (echo "ERROR: composer is not installed. On Ubuntu: sudo apt install composer" >&2; exit 1)
	@composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

zip: deps
	@test -n "$(VERSION)" || (echo "ERROR: Could not read plugin version from $(PLUGIN_FILE)" >&2; exit 1)
	@command -v zip >/dev/null 2>&1 || (echo "ERROR: zip is not installed. On Ubuntu: sudo apt install zip" >&2; exit 1)
	@rm -f "$(ZIP_PATH)"
	@cd .. && zip -r "$(ZIP_NAME)" "$(PLUGIN_DIR)" \
		-x "$(PLUGIN_DIR)/.git/*" \
		   "$(PLUGIN_DIR)/.github/*" \
		   "$(PLUGIN_DIR)/tests/*" \
		   "$(PLUGIN_DIR)/*.zip" \
		   "$(PLUGIN_DIR)/.DS_Store" \
		   "$(PLUGIN_DIR)/Thumbs.db" \
		   "$(PLUGIN_DIR)/composer.lock" \
		   "$(PLUGIN_DIR)/parish-forms/*" \
		   "$(PLUGIN_DIR)/church-site-controls/*"
	@echo
	@echo "Built: $(ZIP_PATH)"

parish-forms:
	@test -n "$(PARISH_VERSION)" || (echo "ERROR: Could not read plugin version from $(PARISH_PLUGIN_FILE)" >&2; exit 1)
	@command -v zip >/dev/null 2>&1 || (echo "ERROR: zip is not installed. On Ubuntu: sudo apt install zip" >&2; exit 1)
	@rm -f "$(PARISH_ZIP_PATH)"
	@cd . && zip -r "$(PARISH_ZIP_PATH)" parish-forms \
		-x "parish-forms/*.zip" \
		   "parish-forms/tests/*" \
		   "parish-forms/.DS_Store" \
		   "parish-forms/Thumbs.db"
	@echo
	@echo "Built: $(PARISH_ZIP_PATH)"

test-parish-forms:
	@find parish-forms -name '*.php' -print0 | xargs -0 -n1 php -l
	@php parish-forms/tests/test-validation.php
	@command -v node >/dev/null 2>&1 && node --check parish-forms/assets/frontend.js && node --check parish-forms/assets/form-editor.js || true

clean:
	@rm -f "$(ZIP_PATH)" "$(PARISH_ZIP_PATH)" "$(CSC_ZIP_PATH)" "$(CPD_ZIP_PATH)"
	@echo "Removed: $(ZIP_PATH) and $(PARISH_ZIP_PATH)"

CSC_VERSION := $(shell sed -n 's/^[[:space:]]*\* Version:[[:space:]]*//p' church-site-controls/church-site-controls.php | head -n 1)
CSC_ZIP_PATH := ../church-site-controls-$(CSC_VERSION).zip
.PHONY: church-site-controls test-church-site-controls
church-site-controls:
	@test -n "$(CSC_VERSION)"
	@rm -f "$(CSC_ZIP_PATH)"
	@zip -qr "$(CSC_ZIP_PATH)" church-site-controls -x 'church-site-controls/tests/*'
	@echo "Built: $(CSC_ZIP_PATH)"

test-church-site-controls:
	@find church-site-controls -name '*.php' -print0 | xargs -0 -n1 php -l
	@php church-site-controls/tests/run.php
	@php church-site-controls/tests/promotions-preview.php
	@php church-site-controls/tests/promotions-admin.php
	@php church-site-controls/tests/production-site-guard.php
	@php church-site-controls/tests/frontend-site-identity.php
	@php church-site-controls/tests/parish-alert-rules.php
	@php church-site-controls/tests/parish-alert-integration.php
	@node --check church-site-controls/assets/parish-alerts.js
	@node --check church-site-controls/assets/parish-alert-admin.js
	@node church-site-controls/tests/parish-alert-layout.js
	@php church-site-controls/tests/parish-highlights.php
	@node --check church-site-controls/assets/parish-highlights.js
	@node --check church-site-controls/assets/parish-highlights-admin.js
	@node church-site-controls/tests/parish-highlights-render.js
	@node --check church-site-controls/assets/promotions-preview.js
	@node church-site-controls/tests/promotions-layout.js
	@command -v node >/dev/null 2>&1 && node --check church-site-controls/assets/promotions-preview.js && node --check church-site-controls/assets/promotions-admin.js || true

CPD_VERSION := $(shell sed -n 's/^[[:space:]]*\* Version:[[:space:]]*//p' church-plugin-deployer/church-plugin-deployer.php | head -n 1)
CPD_ZIP_PATH := ../church-plugin-deployer-$(CPD_VERSION).zip
.PHONY: church-plugin-deployer test-church-plugin-deployer
church-plugin-deployer:
	@test -n "$(CPD_VERSION)"
	@rm -f "$(CPD_ZIP_PATH)"
	@zip -qr "$(CPD_ZIP_PATH)" church-plugin-deployer -x 'church-plugin-deployer/tests/*'
	@echo "Built: $(CPD_ZIP_PATH)"

test-church-plugin-deployer:
	@find church-plugin-deployer -name '*.php' -print0 | xargs -0 -n1 php -l
	@php church-plugin-deployer/tests/run.php
