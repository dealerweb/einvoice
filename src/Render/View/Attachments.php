<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Render\View;

use Dealerweb\EInvoice\ModelValues;

/**
 * The additional supporting documents (BG-24): reference, description, the attached file with its type and
 * size, or its external location. The invoiced object of UBL (a document reference with the type code 130) is in
 * KoSIT's model a supporting document as well: the head shows it as the object (BT-18), a row only what it says beyond.
 *
 * @internal
 */
final class Attachments extends Section
{
    /**
     * @return list<array<string, mixed>>
     */
    public function build(): array
    {
        $files = $this->invoice->attachments();
        $objects = [];
        $identifiers = $this->data['Invoiced_object_identifier'] ?? null;
        foreach (is_array($identifiers) && array_is_list($identifiers) ? $identifiers : [$identifiers] as $identifier) {
            $source = ModelValues::source($identifier);
            if ($source !== '') {
                $objects[] = substr($source, 0, (int) strrpos($source, '/'));
            }
        }
        $attachments = [];
        foreach ($this->groups($this->data['ADDITIONAL_SUPPORTING_DOCUMENTS'] ?? null) as $index => $document) {
            $file = isset($files[$index]) ? $this->fileText($files[$index]) : null;

            [$description, $more] = TextLayout::cellParts($this->text($document['Supporting_document_description'] ?? null));
            $location = $this->value($document['External_document_location'] ?? null);
            $extras = $this->attachedRows('attachment:' . $index);
            if ($description === null && $file === null && $location === null && $extras === []
                && in_array(ModelValues::source($document), $objects, true)) {
                continue;
            }
            $attachments[] = [
                'reference' => $this->value($document['Supporting_document_reference'] ?? null),
                'description' => $description,
                'more' => $more,
                'file' => $file,
                'location' => $location,
                'extras' => $extras,
            ];
        }

        return $attachments;
    }
}
