import { Suspense, type ReactNode } from "react";

import StorefrontHeader752
    from "@/components/layout/StorefrontHeader752";

type Props = {
    children: ReactNode;
    params: Promise<{
        locale: string;
    }>;
};

export default function GeneralLayout({
                                          children,
                                          params,
                                      }: Props) {
    return (
        <>
            <Suspense
                fallback={
                    <div
                        aria-hidden="true"
                        className="h-[115px] bg-white xl:h-[204px]"
                    />
                }
            >
                <StorefrontHeader752 params={params} />
            </Suspense>

            {children}
        </>
    );
}