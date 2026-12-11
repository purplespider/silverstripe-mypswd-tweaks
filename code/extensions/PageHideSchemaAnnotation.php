<?php

namespace PurpleSpider\SSTweaks;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\View\Requirements;

/**
 * PageHideSchemaAnnotation Extension
 *
 * Removes the Schema tab that dorsetdigital/silverstripe-schema-manager adds to
 * every page for manual Event/Service annotations. Service markup earns no rich
 * result, and Event markup belongs on the event's own page type or DataObject,
 * built from its existing fields through updateSchemaManagerEntities.
 *
 * Bring the tab back on a site with:
 *
 *   SilverStripe\CMS\Model\SiteTree:
 *     schema_page_annotations: true
 *
 * Pages that already have an annotation keep the tab, so it can still be edited or cleared.
 */
class PageHideSchemaAnnotation extends Extension
{
    private static bool $schema_page_annotations = false;

    protected function updateCMSFields(FieldList $fields)
    {
        // Keep the tab where an annotation is already saved, so it can still be edited or cleared
        if ($this->owner->config()->get('schema_page_annotations') || $this->owner->SchemaAnnotationType) {
            return;
        }

        $tab = $fields->findTab('Root.Schema');
        if (!$tab) {
            return;
        }

        // Only the module's own fields, so a page type's own Schema tab or fields survive.
        foreach ($tab->Fields()->toArray() as $field) {
            if (str_starts_with((string) $field->getName(), 'SchemaAnnotation')) {
                $tab->Fields()->remove($field);
            }
        }
        if (!$tab->Fields()->count()) {
            $fields->removeByName('Schema');
        }

        Requirements::block('dorsetdigital/silverstripe-schema-manager:client/dist/js/page-annotations.js');
    }
}
