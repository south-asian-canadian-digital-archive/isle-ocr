<?php

namespace Drupal\sacda_ocr\Plugin\Action;

use Drupal\Core\Entity\EntityInterface;
use Drupal\islandora\Exception\IslandoraDerivativeException;
use Drupal\islandora_text_extraction\Plugin\Action\GenerateOCRDerivative;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;

/**
 * OCR derivative that reads the item's metadata first.
 *
 * Whether to OCR:
 * - field_ocr "always" / "never" on the item wins (set at ingest);
 * - Page and Digital Document items always (scans of text, PDFs);
 * - Image items when a resource type says text (TEXT_RESOURCE_TYPES);
 * - nothing else.
 * Skipping throws IslandoraDerivativeException, which Islandora logs at info
 * level and treats as "no message", so no job reaches the queue.
 *
 * Languages: field_language terms, by their ISO 639-2 authority link, become
 * Tesseract codes passed as `-l a -l b` (one flag each: scyllaridae rejects
 * `+` in args while SCYLLARIDAE_ALLOW_INSECURE_ARGS is false). hypercube (conf/hypercube/cmd.sh) adds
 * English, drops models it lacks, and falls back to its own probe when no
 * non-English language is given.
 */
class MetadataOcrDerivative extends GenerateOCRDerivative {

  /**
   * Model URIs whose items are always text.
   */
  const TEXT_MODELS = [
    'http://id.loc.gov/ontologies/bibframe/part',
    'https://schema.org/DigitalDocument',
  ];

  /**
   * Resource types (LOC resourceTypes code => English name) that carry text.
   *
   * Matched by authority-link code, or by name for terms without a link.
   * Still Image and Photograph are left out on purpose: set field_ocr to
   * "always" on posters and captioned photos.
   */
  const TEXT_RESOURCE_TYPES = [
    'txt' => 'Text',
    'nws' => 'Newspaper',
    'man' => 'Manuscript',
    'map' => 'Map',
    'car' => 'Cartographic',
    'bke' => 'Book',
    'per' => 'Periodical',
    'pri' => 'Print',
  ];

  /**
   * ISO 639-2/B codes whose Tesseract model uses the 639-2/T (or another) code.
   */
  const LANGUAGE_CODES = [
    'per' => 'fas', 'chi' => 'chi_sim', 'ger' => 'deu', 'fre' => 'fra',
    'dut' => 'nld', 'gre' => 'ell', 'arm' => 'hye', 'bur' => 'mya',
    'cze' => 'ces', 'geo' => 'kat', 'ice' => 'isl', 'mac' => 'mkd',
    'may' => 'msa', 'rum' => 'ron', 'slo' => 'slk', 'tib' => 'bod',
    'wel' => 'cym', 'alb' => 'sqi', 'baq' => 'eus',
  ];

  /**
   * {@inheritdoc}
   */
  protected function generateData(EntityInterface $entity) {
    if ($entity instanceof NodeInterface && !static::shouldOcr($entity)) {
      throw new IslandoraDerivativeException(sprintf('OCR skipped for node %d: its metadata does not indicate text.', $entity->id()));
    }
    $data = parent::generateData($entity);
    if ($entity instanceof NodeInterface && ($languages = static::languages($entity))) {
      $flags = implode(' ', array_map(fn($code) => "-l $code", $languages));
      $data['args'] = trim(($data['args'] ?? '') . ' ' . $flags);
    }
    return $data;
  }

  /**
   * Whether this item's metadata says it carries text.
   */
  public static function shouldOcr(NodeInterface $node): bool {
    if ($node->hasField('field_ocr') && !$node->get('field_ocr')->isEmpty()) {
      return $node->get('field_ocr')->value === 'always';
    }
    foreach (static::terms($node, 'field_model') as $term) {
      if (array_intersect(static::uris($term), static::TEXT_MODELS)) {
        return TRUE;
      }
    }
    foreach (static::terms($node, 'field_resource_type') as $term) {
      foreach (static::uris($term) as $uri) {
        if (isset(static::TEXT_RESOURCE_TYPES[basename($uri)]) && str_contains($uri, 'resourceTypes')) {
          return TRUE;
        }
      }
      if (in_array($term->label(), static::TEXT_RESOURCE_TYPES, TRUE)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Tesseract language codes from field_language, in field order.
   *
   * @return string[]
   *   Codes such as "pan", "urd"; empty when nothing usable is catalogued.
   */
  public static function languages(NodeInterface $node): array {
    $codes = [];
    foreach (static::terms($node, 'field_language') as $term) {
      foreach (static::uris($term) as $uri) {
        if (preg_match('#/iso639-2/([a-z]{3})$#', $uri, $m)) {
          $codes[] = static::LANGUAGE_CODES[$m[1]] ?? $m[1];
        }
      }
    }
    return array_values(array_unique($codes));
  }

  /**
   * Referenced taxonomy terms of a field, or none if the node lacks it.
   *
   * @return \Drupal\taxonomy\TermInterface[]
   *   The terms.
   */
  protected static function terms(NodeInterface $node, string $field): array {
    if (!$node->hasField($field)) {
      return [];
    }
    return array_filter($node->get($field)->referencedEntities(), fn($t) => $t instanceof TermInterface);
  }

  /**
   * Every URI on a term: external URI and authority links.
   *
   * @return string[]
   *   The URIs.
   */
  protected static function uris(TermInterface $term): array {
    $uris = [];
    foreach (['field_external_uri', 'field_authority_link'] as $field) {
      if ($term->hasField($field)) {
        foreach ($term->get($field) as $item) {
          if (!empty($item->uri)) {
            $uris[] = $item->uri;
          }
        }
      }
    }
    return $uris;
  }

}
