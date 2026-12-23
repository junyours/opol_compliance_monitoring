import { useEffect, useState } from 'react';
import { Dialog } from '@headlessui/react';
import { usePage } from '@inertiajs/react';
import { CheckCircleIcon } from '@heroicons/react/24/outline';
import Modal from '@/Components/Modal';

export default function EmailVerificationSuccessModal() {
    const { url } = usePage();
    const [show, setShow] = useState(false);

    useEffect(() => {
        const query = new URLSearchParams(url.split('?')[1] || '');
        setShow(query.get('verified') === '1');
    }, [url]);

    const close = () => {
        setShow(false);

        const currentUrl = new URL(window.location.href);
        currentUrl.searchParams.delete('verified');
        window.history.replaceState(window.history.state, '', currentUrl);
    };

    return (
        <Modal show={show} onClose={close} maxWidth="md">
            <div className="p-8 text-center">
                <CheckCircleIcon className="mx-auto h-16 w-16 text-green-500" />
                <Dialog.Title as="h2" className="mt-4 text-2xl font-bold text-gray-900">
                    Email verified successfully!
                </Dialog.Title>
                <Dialog.Description className="mt-2 text-sm text-gray-600">
                    Your email address is verified. You can now continue using your account.
                </Dialog.Description>
                <button
                    type="button"
                    onClick={close}
                    className="mt-6 inline-flex w-full justify-center rounded-lg bg-green-600 px-4 py-2 font-semibold text-white shadow-sm transition hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
                >
                    Continue
                </button>
            </div>
        </Modal>
    );
}
