<?php
namespace verbb\manytomany\helpers;

use verbb\manytomany\fields\ManyToManyField;

use Craft;
use craft\base\ElementInterface;
use craft\helpers\Json;

use Throwable;

/**
 * Signs the selection a user saves on a draft, so applying the draft later can be authorized as that user rather
 * than whoever publishes it.
 */
class DraftAuthorization
{
    // Constants
    // =========================================================================

    private const PURPOSE = 'manytomany.draft-selection';
    private const VERSION = 1;


    // Static Methods
    // =========================================================================

    /**
     * Returns the signed claims plus their `token`.
     */
    public static function create(ManyToManyField $field, ElementInterface $draft, array $ids, int $actorId): array
    {
        $claims = self::_claims($field, $draft, $ids, $actorId);
        $token = base64_encode(Craft::$app->getSecurity()->hashData(Json::encode($claims)));

        return $claims + ['token' => $token];
    }

    /**
     * Returns the claims plus their `token` when the token was signed for exactly this field, draft, site and IDs.
     */
    public static function validate(ManyToManyField $field, ElementInterface $draft, array $ids, string $token): ?array
    {
        try {
            $signedData = base64_decode($token, true);

            if ($signedData === false) {
                return null;
            }

            $data = Craft::$app->getSecurity()->validateData($signedData);

            if ($data === false) {
                return null;
            }

            $claims = Json::decode($data);

            if (!is_array($claims) || !is_int($claims['actorId'] ?? null)) {
                return null;
            }

            if ($claims !== self::_claims($field, $draft, $ids, $claims['actorId'])) {
                return null;
            }

            return $claims + ['token' => $token];
        } catch (Throwable) {
            return null;
        }
    }


    // Private Methods
    // =========================================================================

    private static function _claims(ManyToManyField $field, ElementInterface $draft, array $ids, int $actorId): array
    {
        return [
            'purpose' => self::PURPOSE,
            'version' => self::VERSION,
            'actorId' => $actorId,
            'draftUid' => $draft->uid,
            'siteId' => $draft->siteId,
            'field' => $field->getAuthorizationIdentity(),
            // Changing these settings invalidates existing draft selections. Only add a setting here, or change this
            // list, with a version bump and a plan for drafts already signed under the old claims.
            'config' => hash('sha256', Json::encode([
                'sourceElementType' => $field->sourceElementType,
                'sourceType' => $field->source['type'] ?? null,
                'sourceValue' => $field->source['value'] ?? null,
                'singleField' => $field->singleField,
                'entryTypes' => array_values($field->entryTypes),
                'maxRelations' => $field->maxRelations,
            ])),
            'ids' => $ids,
        ];
    }
}
