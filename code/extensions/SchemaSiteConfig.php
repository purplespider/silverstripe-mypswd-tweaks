<?php

namespace PurpleSpider\SSTweaks;

use DorsetDigital\SchemaManager\Model\Schema\OrganisationSchema;
use SilverStripe\Assets\Image;
use SilverStripe\CMS\Controllers\RootURLController;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextareaField;
use SilverStripe\ORM\DB;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * SchemaSiteConfig Extension
 *
 * Adds Business type and Description fields to the Schema tab of
 * dorsetdigital/silverstripe-schema-manager, and applies them to the
 * site-wide Organization entity.
 *
 * Only applied when that module is installed (see _config/schema.yml),
 * so sites without it get no fields, columns or errors.
 *
 * Project YAML can supply starting values in `schema_defaults`. They are
 * applied once, on the first db:build after they are added, and only to
 * empty fields, so later CMS edits are never overwritten.
 */

class SchemaSiteConfig extends Extension
{
    private static $db = [
        'SchemaBusinessType' => 'Varchar(100)',
        'SchemaDescription' => 'Text',
        'SchemaDefaultsApplied' => 'Boolean',
    ];

    /**
     * Starting values, as SiteConfig field => value, e.g.
     *
     *   SilverStripe\SiteConfig\SiteConfig:
     *     schema_defaults:
     *       SchemaBusinessType: ProfessionalService
     *       SchemaOrganisationPhone: '+44 1463 000000'
     *       SchemaOrganisationSameAs:
     *         - 'https://www.facebook.com/example'
     *       SchemaOrganisationLogo: 'themes/app/images/logo.png'
     *
     * Lists are joined one per line. SchemaOrganisationLogo is a file path
     * relative to the project root, imported into assets/schema.
     */
    private static $schema_defaults = [];

    /**
     * Schema.org types offered in the CMS, as type => label.
     * Override in project YAML to add or remove options.
     */
    private static $schema_business_types = [
        'LocalBusiness' => 'Local business (premises customers visit)',
        'ProfessionalService' => 'Professional service (e.g. accountant, designer, consultant)',
        'NGO' => 'Charity or non-profit',
        'EducationalOrganization' => 'School, college or training provider',
        'SportsOrganization' => 'Sports club or association',
        'Store' => 'Shop',
        'FoodEstablishment' => 'Café, restaurant or bar',
        'LodgingBusiness' => 'Accommodation (e.g. hotel, B&B, campsite)',
    ];

    protected function updateCMSFields(FieldList $fields)
    {
        $type = DropdownField::create(
            'SchemaBusinessType',
            'Business type',
            $this->getOwner()->config()->get('schema_business_types')
        )
            ->setEmptyString('Organisation (general)')
            ->setDescription('The closest match. Leave as Organisation if none fit.');

        $description = TextareaField::create('SchemaDescription', 'Description')
            ->setRows(3)
            ->setDescription('One or two plain sentences on what the organisation does and where. Defaults to the home page meta description when left blank.');

        if ($fields->dataFieldByName('SchemaOrganisationName')) {
            $fields->insertAfter('SchemaOrganisationName', $type);
            $fields->insertAfter('SchemaBusinessType', $description);
        } else {
            $fields->addFieldsToTab('Root.Schema', [$type, $description]);
        }
    }

    protected function updateSchemaManagerEntities(array &$entities)
    {
        $data = array_filter([
            '@type' => $this->getOwner()->SchemaBusinessType,
            'description' => $this->getSchemaDescriptionText(),
        ]);

        if (!$data) {
            return;
        }

        foreach ($entities as $entity) {
            if ($entity instanceof OrganisationSchema) {
                $entity->update($data);
            }
        }
    }

    public function getSchemaDescriptionText(): ?string
    {
        $description = trim((string) $this->getOwner()->SchemaDescription);

        if ($description === '') {
            $home = SiteTree::get()
                ->filter('URLSegment', RootURLController::config()->get('default_homepage_link'))
                ->first();
            $description = $home ? trim((string) $home->MetaDescription) : '';
        }

        return $description !== '' ? $description : null;
    }

    protected function onRequireDefaultRecords()
    {
        $defaults = SiteConfig::config()->get('schema_defaults');
        if (!$defaults) {
            return;
        }

        $config = SiteConfig::current_site_config();
        if ($config->SchemaDefaultsApplied) {
            return;
        }

        foreach ($defaults as $field => $value) {
            if ($field === 'SchemaOrganisationLogo') {
                if (!$config->SchemaOrganisationLogoID && ($logo = $this->importSchemaLogo((string) $value))) {
                    $config->SchemaOrganisationLogoID = $logo->ID;
                }
                continue;
            }

            if (is_array($value)) {
                $value = implode("\n", $value);
            }

            if ($config->hasField($field) && trim((string) $config->$field) === '') {
                $config->$field = $value;
            }
        }

        $config->SchemaDefaultsApplied = true;
        $config->write();

        DB::alteration_message('Schema details applied from schema_defaults', 'created');
    }

    private function importSchemaLogo(string $path): ?Image
    {
        $source = BASE_PATH . '/' . ltrim($path, '/');
        if ($path === '' || !is_file($source)) {
            DB::alteration_message("Schema logo not found: $path", 'error');
            return null;
        }

        $logo = Image::create();
        $logo->setFromLocalFile($source, 'schema/' . basename($source));
        $logo->write();
        $logo->publishSingle();

        return $logo;
    }
}
