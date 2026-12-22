// Dropzone upload for the documents of a conference.
import Dropzone from 'dropzone';
import 'dropzone/dist/dropzone.css';
import {setSnackbar} from './myToastr';
import {trans} from '../translator';

const DOMAIN = 'ux_message';

const DROP_AREA_ID = 'roomDocumentDropzone';
const PREVIEW_ID = 'roomDocumentPreview';
const FALLBACK_ID = 'roomDocumentFallback';
const LIST_ID = 'roomDocumentList';
const EMPTY_ID = 'roomDocumentEmpty';

function appendDocuments(uploadedDocuments) {
    const upload = document.getElementById('roomDocumentUpload');
    if (!upload) {
        return;
    }

    let list = document.getElementById(LIST_ID);
    if (!list) {
        const empty = document.getElementById(EMPTY_ID);
        if (empty) {
            empty.remove();
        }
        list = document.createElement('ul');
        list.id = LIST_ID;
        list.className = 'list-group mb-3';
        upload.parentNode.insertBefore(list, upload);
    }

    uploadedDocuments.forEach(function (uploadedDocument) {
        const item = document.createElement('li');
        item.className = 'list-group-item d-flex justify-content-between align-items-center';
        const name = document.createElement('span');
        name.innerHTML = '<i class="fa-solid fa-file-pdf me-2"></i>';
        name.append(uploadedDocument.name);
        const size = document.createElement('span');
        size.className = 'text-muted';
        size.textContent = (uploadedDocument.size / 1024).toFixed(1) + ' KB';
        item.append(name, size);
        list.append(item);
    });
}

function initDocumentUpload(scope) {
    const form = scope.querySelector('#roomDocumentUpload form');
    if (!form || form.dataset.documentUploadInitialized) {
        return;
    }
    form.dataset.documentUploadInitialized = 'true';

    // Dropzone brings its own file input. The input of the Symfony form would add
    // an empty entry to the upload, so the whole fallback block is dropped here
    // and only stays in place for browsers without JavaScript.
    const fallback = document.getElementById(FALLBACK_ID);
    if (fallback) {
        fallback.remove();
    }
    const dropArea = document.getElementById(DROP_AREA_ID);
    if (dropArea) {
        dropArea.classList.remove('d-none');
    }

    const dropzone = new Dropzone(form, {
        url: form.getAttribute('action'),
        paramName: 'room_document_upload[files]',
        uploadMultiple: true,
        autoProcessQueue: false,
        maxFilesize: 20,
        acceptedFiles: '.pdf,application/pdf',
        clickable: '#' + DROP_AREA_ID,
        previewsContainer: '#' + PREVIEW_ID,
        addRemoveLinks: true,
        dictRemoveFile: trans('ROOM_DOCUMENTS_REMOVE_FILE', {}, DOMAIN),
        dictDefaultMessage: '',
        headers: {'X-Requested-With': 'XMLHttpRequest'},
    });

    const uploaded = [];
    let failure = null;
    dropzone.on('success', function (file) {
        uploaded.push({name: file.name, size: file.size});
    });
    dropzone.on('error', function (file, message) {
        failure = message;
    });
    dropzone.on('queuecomplete', function () {
        dropzone.removeAllFiles();
        if (failure !== null) {
            setSnackbar(failure, '', 'red', false, '0x00', 6000);
            failure = null;
            uploaded.length = 0;

            return;
        }
        appendDocuments(uploaded);
        uploaded.length = 0;
        setSnackbar(trans('ROOM_DOCUMENTS_UPLOADED', {}, DOMAIN), '', 'green', false, '0x00', 4000);
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        // Dropzone copies every button of the form into the request, so the server
        // cannot tell which one was pressed. The intent is set explicitly instead.
        const intent = form.querySelector('input[name="room_document_upload[intent]"]');
        if (intent && event.submitter && event.submitter.value) {
            intent.value = event.submitter.value;
        }
        if (dropzone.getQueuedFiles().length === 0) {
            setSnackbar(trans('ROOM_DOCUMENTS_PICK_FILE', {}, DOMAIN), '', 'red', false, '0x00', 5000);

            return;
        }
        dropzone.processQueue();
    });
}

document.addEventListener('shown.bs.modal', function (event) {
    initDocumentUpload(event.target);
});
