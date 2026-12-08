import React from "react";
import Pos from "./components/Pos";
import PosDigital from "./components/PosDigital";
import PosDigitalNew from "./components/PosDigitalNew";
import Purchase from "./components/Purchase/Purchase";
import { createRoot } from "react-dom/client";


const getDraftButtonSetting = (element) => {
    return element?.dataset.draftButton === "1";
};

const getCustomFieldButtonSetting = (element) => {
    return element?.dataset.customFieldButton === "1";
};

const getCustomInvoiceNumberSetting = (element) => {
    return element?.dataset.customInvoiceNumber === "1";
};

const getPoNumberSetting = (element) => {
    return element?.dataset.poNumber === "1";
};

const getFbrEnabled = (element) => {
    return element?.dataset.fbrEnabled === "1";
};

const getSuperAdminSetting = (element) => {
    return element?.dataset.isSuperAdmin === "1";
};

const getPackingInfoSetting = (element) => {
    return element?.dataset.packingInfo === "1";
};


// POS
const cartElement = document.getElementById("cart");

if (cartElement) {
    const businessType = cartElement.dataset.businessType;
    const draftButtonEnabled = getDraftButtonSetting(cartElement);
    const fbrEnabled = getFbrEnabled(cartElement);
    const packingInfoEnabled = getPackingInfoSetting(cartElement);

    const cartRoot = createRoot(cartElement);

    cartRoot.render(
        <Pos
            businessType={businessType}
            draftButtonEnabled={draftButtonEnabled}
            fbrEnabled={fbrEnabled}
            packingInfoEnabled={packingInfoEnabled}
        />
    );
}


// POS Digital
const cartDigitalInvoiceElement = document.getElementById("cartDigitalInvoice");

if (cartDigitalInvoiceElement) {

    const draftButtonEnabled = getDraftButtonSetting(cartDigitalInvoiceElement);
    const customInvoiceNumberEnabled = getCustomInvoiceNumberSetting(cartDigitalInvoiceElement);
    const poNumberEnabled = getPoNumberSetting(cartDigitalInvoiceElement);
    const fbrEnabled = getFbrEnabled(cartDigitalInvoiceElement);
    const packingInfoEnabled = getPackingInfoSetting(cartDigitalInvoiceElement);
    const cartRoot = createRoot(cartDigitalInvoiceElement);

    cartRoot.render(
        <PosDigital
            draftButtonEnabled={draftButtonEnabled}
            customInvoiceNumberEnabled={customInvoiceNumberEnabled}
            poNumberEnabled={poNumberEnabled}
            fbrEnabled={fbrEnabled}
            packingInfoEnabled={packingInfoEnabled}
        />
    );
}


// POS Digital New
const cartDigitalInvoiceNewElement = document.getElementById("cartDigitalInvoiceNew");

if (cartDigitalInvoiceNewElement) {

    const draftButtonEnabled = getDraftButtonSetting(cartDigitalInvoiceNewElement);
    const customFieldButtonEnabled = getCustomFieldButtonSetting(cartDigitalInvoiceNewElement);
    const customInvoiceNumberEnabled = getCustomInvoiceNumberSetting(cartDigitalInvoiceNewElement);
    const poNumberEnabled = getPoNumberSetting(cartDigitalInvoiceNewElement);
    const fbrEnabled = getFbrEnabled(cartDigitalInvoiceNewElement);
    const packingInfoEnabled = getPackingInfoSetting(cartDigitalInvoiceNewElement);
    const isSuperAdmin = getSuperAdminSetting(cartDigitalInvoiceNewElement);
    const cartRoot = createRoot(cartDigitalInvoiceNewElement);

    cartRoot.render(
        <PosDigitalNew
            draftButtonEnabled={draftButtonEnabled}
            customFieldButtonEnabled={customFieldButtonEnabled}
            customInvoiceNumberEnabled={customInvoiceNumberEnabled}
            poNumberEnabled={poNumberEnabled}
            fbrEnabled={fbrEnabled}
            packingInfoEnabled={packingInfoEnabled}
            isSuperAdmin={isSuperAdmin}
        />
    );
}


// Purchase
if (document.getElementById("purchase")) {

    const purchaseRoot = createRoot(
        document.getElementById("purchase")
    );

    purchaseRoot.render(<Purchase />);
}