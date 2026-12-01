import StorefrontCatalog752, {
    catalogMetadata752,
    type StorefrontCatalogProps752,
} from "@/components/catalog/StorefrontCatalog752";

export async function generateMetadata(
    props: StorefrontCatalogProps752,
) {
    return catalogMetadata752(props);
}

export default function Page(
    props: StorefrontCatalogProps752,
) {
    return <StorefrontCatalog752 {...props} />;
}