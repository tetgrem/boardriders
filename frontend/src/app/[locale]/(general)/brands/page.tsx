import StorefrontBrands752, {
    brandsMetadata752,
    type BrandsProps752,
} from "@/components/catalog/StorefrontBrands752";

export async function generateMetadata(
    props: BrandsProps752,
) {
    return brandsMetadata752(props);
}

export default function Page(
    props: BrandsProps752,
) {
    return <StorefrontBrands752 {...props} />;
}