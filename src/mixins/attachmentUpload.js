/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { showError } from '@nextcloud/dialogs'
import { formatFileSize } from '@nextcloud/files'
// eslint-disable-next-line import/no-unresolved
import PQueue from 'p-queue'
import { mapActions } from 'pinia'
import { useAttachmentStore } from '../stores/attachment.js'
import { useBoardStore } from '../stores/board.js'

const queue = new PQueue({ concurrency: 2 })
let nextUploadId = 0

export default {
	data() {
		return {
			uploadQueue: {},
		}
	},
	methods: {
		async onLocalAttachmentSelected(file, type) {
			if (this.maxUploadSize > 0 && file.size > this.maxUploadSize) {
				showError(
					t('deck', 'Failed to upload {name}', { name: file.name }) + ' - '
						+ t('deck', 'Maximum file size of {size} exceeded', { size: formatFileSize(this.maxUploadSize) }),
				)
				return
			}

			const uploadId = nextUploadId++
			const cardId = this.cardId
			const boardId = useBoardStore().currentBoard?.id
			this.uploadQueue[uploadId] = {
				progress: 0,
				name: file.name,
			}
			const bodyFormData = new FormData()
			bodyFormData.append('cardId', cardId)
			bodyFormData.append('type', type)
			bodyFormData.append('file', file)
			await queue.add(async () => {
				try {
					await this.createAttachment({
						cardId,
						boardId,
						formData: bodyFormData,
						onUploadProgress: (e) => {
							const percentCompleted = Math.round((e.loaded * 100) / e.total)
							console.debug(percentCompleted)
							this.uploadQueue[uploadId].progress = percentCompleted
						},
					})
				} catch (err) {
					const data = err.response?.data
					if (data?.status === 409) {
						this.overwriteAttachment = data.data
						this.modalShow = true
					} else {
						showError(data?.message ?? t('deck', 'Failed to upload {name}', { name: file.name }))
					}
				} finally {
					delete this.uploadQueue[uploadId]
				}
			})

		},
		...mapActions(useAttachmentStore, [
			'createAttachment',
			'updateAttachment',
		]),

		overrideAttachment() {
			const bodyFormData = new FormData()
			bodyFormData.append('cardId', this.cardId)
			bodyFormData.append('type', 'deck_file')
			bodyFormData.append('file', this.file)
			this.updateAttachment({
				cardId: this.cardId,
				attachment: this.overwriteAttachment,
				formData: bodyFormData,
			})

			this.modalShow = false
		},

	},
}
