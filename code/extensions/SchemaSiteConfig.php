<?php

namespace PurpleSpider\SSTweaks;

use DorsetDigital\SchemaManager\Model\Schema\OrganisationSchema;
use SilverStripe\CMS\Controllers\RootURLController;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextareaField;

/**
 * SchemaSiteConfig Extension
 *
 * Adds Business type and Description fields to the Schema tab of
 * dorsetdigital/silverstripe-schema-manager, and applies them to the
 * site-wide Organization entity.
 *
 * Only applied when that module is installed (see _config/schema.yml),
 * so sites without it get no fields, columns or errors.
 */

class SchemaSiteConfig extends Extension
{
    private static $db = [
        'SchemaBusinessType' => 'Varchar(100)',
        'SchemaDescription' => 'Text',
    ];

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
}
